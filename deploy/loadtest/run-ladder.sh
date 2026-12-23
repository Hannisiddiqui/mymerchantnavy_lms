#!/usr/bin/env bash
# Runs on the TEST server from /root, after any running soak: 100, 250, 500 and 1000 students, then a 3-hour 1000-student soak.
set -u
cd /root
while systemctl is-active -q lms-soak; do sleep 60; done
cp soak.log soak-600.log
reset() { mysql mmp_lms -e 'delete a from attempt_answers a join test_attempts t on t.id=a.test_attempt_id join users u on u.id=t.user_id where u.email like "load%@example.com"; delete t from test_attempts t join users u on u.id=t.user_id where u.email like "load%@example.com";'; }
cp seed.php /tmp/seed.php
(cd /var/www/lms/backend && sudo -u www-data STUDENTS=1000 php /tmp/seed.php) > tokens.json || exit 1
ulimit -n 8192
for n in 100 250 500 1000; do
  reset; timeout 700 vmstat -n 5 > vm-$n.log & mon=$!
  python3 loadtest.py 127.0.0.1 tokens.json --users $n --ramp 60 --every 10 --duration 300 > run-$n.log 2>&1
  kill $mon 2>/dev/null
done
reset; timeout 11000 vmstat -n 30 > vm-soak1000.log & mon=$!
python3 loadtest.py 127.0.0.1 tokens.json --users 1000 --ramp 300 --every 36 --duration 10800 > soak-1000.log 2>&1
kill $mon 2>/dev/null
