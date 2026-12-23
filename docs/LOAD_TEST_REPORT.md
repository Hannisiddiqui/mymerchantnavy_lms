# Load test report, 14 December 2026

VPS: 4 vCPU, 15 GB RAM. Test: 150 questions, 180 minutes. Scripts: `deploy/loadtest/`.

| Students | Length | Save interval | Answers each | Saves | Save p95 | Submit median / max (all at once) | Errors |
|---|---|---|---|---|---|---|---|
| 100 | 5 min | 10 s | about 26 | 2,660 | 19 ms | 0.5 s / 0.9 s | none |
| 250 | 5 min | 10 s | about 26 | 6,610 | 19 ms | 1.5 s / 2.8 s | none |
| 500 | 5 min | 10 s | about 26 | 13,209 | 20 ms | 3.4 s / 6.4 s | none |
| 1,000 | 5 min | 10 s | about 26 | 26,504 | 22 ms | 7.1 s / 13.6 s | none |
| 600 | 3 h | 36 s | 150 | 177,056 | 19 ms | 16.1 s / 29.4 s | none |
| 1,000 | 3 h | 36 s | 150 | 295,180 | 19 ms | 26.2 s / 49.5 s | none |

3-hour 1,000-student run: processor average 14%, peak 100%; lowest free memory 5.4 GB; no application errors.

## Submit fix (15 December 2026)

When a student submits, the app sends all their answers. It saved them one by one (about 4 database queries each), so 1,000 full papers at once meant about 600,000 queries. Now it reads what is already saved, writes only the differences, and checks every question and option in 2 queries.

1,000 students submit a full 150-answer paper at the same moment (the worst case: none of the answers were saved before):

| | Submit median | Slowest | Failed |
|---|---|---|---|
| Before | 26.2 s | 49.5 s | 0 |
| After | 7.9 s | 15.0 s | 0 |

All 1,000 papers were scored on all 150 answers. The web server limit is 60 s.
A first version of the fix wrote every answer with one bulk "insert or update" and caused 353 deadlock errors (HTTP 500) at 1,000 at once; the version above has none. The fix is on the test server and in the working folder, not yet committed.

## Not covered

- Run before the 18 December code copy (free mock test changes); not repeated since.

- The load came from the server itself: no phone networks, TLS from many devices, videos or PDFs.
- No browsers were run, and no sign-in by one-time code.
- Database connection counts and queue depth were not recorded.
