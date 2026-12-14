#!/usr/bin/env bash
# Clears the load-test attempts on the TEST server, then has all 600 start within 2 seconds.
#   bash burst.sh HOST tokens.json
set -euo pipefail
ssh -i ~/.ssh/mmn_vps "root@$1" 'mysql mmp_lms -e "delete a from attempt_answers a join test_attempts t on t.id=a.test_attempt_id join users u on u.id=t.user_id where u.email like \"load%@example.com\"; delete t from test_attempts t join users u on u.id=t.user_id where u.email like \"load%@example.com\";"'
ulimit -n 4096
python3 "$(dirname "$0")/loadtest.py" "$1" "$2" --users 600 --ramp 2 --every 5 --duration 45
