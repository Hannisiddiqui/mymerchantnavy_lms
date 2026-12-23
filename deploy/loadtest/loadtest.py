#!/usr/bin/env python3
"""Simulates students sitting one mock test. Standard library only. Test servers only (accepts a self-signed certificate).

  python3 loadtest.py HOST tokens.json --users 500 --ramp 60 --every 10 --duration 300

Each student opens the test page, starts an attempt, saves an answer every --every seconds (+-50%),
and then everyone submits at the same moment, as when the timer runs out.
"""
import argparse, collections, http.client, json, random, ssl, sys, threading, time

p = argparse.ArgumentParser()
p.add_argument("host"); p.add_argument("tokens")
p.add_argument("--users", type=int, default=500)
p.add_argument("--ramp", type=float, default=60, help="seconds over which students start")
p.add_argument("--every", type=float, default=10, help="seconds between saves per student")
p.add_argument("--full", action="store_true", help="submit a full paper of answers, as after a long test")
p.add_argument("--duration", type=float, default=300, help="seconds from first start to the submit moment")
a = p.parse_args()

seed = json.load(open(a.tokens))
ctx = ssl._create_unverified_context()
times = collections.defaultdict(list)   # step -> seconds
errors = collections.Counter()
lock = threading.Lock()
done = collections.Counter()
T0 = time.time()
SUBMIT_AT = T0 + a.duration


class Student(threading.Thread):
    def __init__(self, token):
        super().__init__(daemon=True)
        self.token, self.conn = token, None

    def call(self, step, method, path, body=None):
        headers = {"Accept": "application/json", "Authorization": "Bearer " + self.token}
        if body is not None:
            body, headers["Content-Type"] = json.dumps(body), "application/json"
        t = time.time()
        for attempt in (1, 2):
            try:
                if self.conn is None:
                    self.conn = http.client.HTTPSConnection(a.host, timeout=60, context=ctx)
                self.conn.request(method, path, body, headers)
                r = self.conn.getresponse()
                raw = r.read()
                break
            except Exception as e:  # a dropped keep-alive connection is retried once, like a browser does
                self.conn = None
                if attempt == 2:
                    with lock: errors[f"{step}: {type(e).__name__}"] += 1
                    return None
        with lock:
            times[step].append(time.time() - t)
            if r.status != 200:
                errors[f"{step}: HTTP {r.status}"] += 1
        return raw if r.status == 200 else None

    def run(self):
        tid = seed["testId"]
        time.sleep(random.uniform(0, a.ramp))
        self.call("page", "GET", f"/tests/{tid}/attempt")
        self.call("me", "GET", "/api/v1/me")
        raw = self.call("start", "POST", f"/api/v1/tests/{tid}/attempts", {})
        if not raw:
            return
        data = json.loads(raw)["data"]
        attempt, questions = data["attemptId"], data["test"]["questions"]
        answers, i = {}, 0
        while True:
            wait = a.every * random.uniform(0.5, 1.5)
            if time.time() + wait >= SUBMIT_AT:
                break
            time.sleep(wait)
            q = questions[i % len(questions)]
            i += 1
            ans = {"selectedOptionId": random.choice(q["options"])["id"], "markedForReview": False, "visited": True}
            answers[str(q["id"])] = ans
            self.call("save", "PUT", f"/api/v1/attempts/{attempt}/answers/{q['id']}", ans)
        if a.full:
            for q in questions:
                answers.setdefault(str(q["id"]), {"selectedOptionId": random.choice(q["options"])["id"], "markedForReview": False, "visited": True})
        time.sleep(max(0, SUBMIT_AT - time.time()) + random.uniform(0, 1))
        if self.call("submit", "POST", f"/api/v1/attempts/{attempt}/submit", {"answers": answers}) is not None:
            with lock:
                done["submitted"] += 1
                done["answers"] += len(answers)


students = [Student(t) for t in seed["tokens"][: a.users]]
assert len(students) == a.users, "not enough tokens"
threading.stack_size(512 * 1024)
for s in students:
    s.start()
for s in students:
    s.join()

print(f"users={a.users} ramp={a.ramp}s save_every={a.every}s run={time.time() - T0:.0f}s")
print(f"{'step':8}{'requests':>10}{'median ms':>11}{'95% ms':>9}{'99% ms':>9}{'max ms':>9}")
for step, v in times.items():
    v.sort()
    pct = lambda q: v[min(len(v) - 1, int(q * len(v)))] * 1000
    print(f"{step:8}{len(v):>10}{pct(.5):>11.0f}{pct(.95):>9.0f}{pct(.99):>9.0f}{v[-1] * 1000:>9.0f}")
print("submitted:", done["submitted"], "of", a.users, "| answers sent:", done["answers"])
print("errors:", dict(errors) or "none")
sys.exit(0 if done["submitted"] == a.users and not errors else 1)
