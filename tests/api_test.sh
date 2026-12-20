#!/usr/bin/env bash
# Automatic checks for the backend API. Use a TEST database: it creates test officers and traders.
# Usage: SUPERVISOR_PASS='...' ./api_test.sh http://localhost/machinga/ <supervisor phone>
set -u
BASE="${1:-http://localhost/machinga/}"; BASE="${BASE%/}/"
SUP_PHONE="${2:?give the supervisor phone}"; SUP_PASS="${SUPERVISOR_PASS:?set SUPERVISOR_PASS}"
TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
echo '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCABAAEADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDLooorhPqwooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigD/9k=' | base64 -d > "$TMP/ok.jpg"     # tiny real JPEG
echo "not an image" > "$TMP/fake.jpg"
newid() { cat /proc/sys/kernel/random/uuid 2>/dev/null || uuidgen | tr 'A-Z' 'a-z'; }
UUID=$(newid); NOW=$(( $(date +%s) * 1000 )); N=$(printf '%06d' $(( (RANDOM * 32768 + RANDOM) % 1000000 )))
A_PHONE="071$N"1; B_PHONE="071$N"2
PASS=0; FAIL=0

check() { # name, expected HTTP code, required text
  if [ "$CODE" = "$2" ] && printf '%s' "$BODY" | grep -q -- "$3"; then echo "PASS  $1"; PASS=$((PASS+1))
  else echo "FAIL  $1 (expected $2 + '$3', got $CODE: $BODY)"; FAIL=$((FAIL+1)); fi
}
call() { # token, page, more curl options
  local token="$1" page="$2"; shift 2
  OUT=$(curl -s -w '\n%{http_code}' -H "X-AUTH-TOKEN: $token" "$@" "$BASE$page")
  CODE=$(printf '%s' "$OUT" | tail -n1); BODY=$(printf '%s' "$OUT" | sed '$d')
}
login() { call "" login.php --data-urlencode "phone=$1" --data-urlencode "password=$2"
  TOKEN=$(printf '%s' "$BODY" | sed -n 's/.*"token":"\([0-9a-f]*\)".*/\1/p'); }
officer() { call "$SUP" officers.php -d action=create -d "full_name=$1" -d "phone=$2" -d zone=Test -d password=test-pass-1; }
upload() { # token, uuid, phone, updated_at, photo file
  call "$1" upload.php --form-string uuid="$2" --form-string full_name="Test Trader" --form-string phone="$3" \
    --form-string gender=Female --form-string business_type=Food --form-string market_area=Kariakoo \
    --form-string daily_capital=50000 --form-string registration_date="$NOW" \
    --form-string latitude=-6.816234 --form-string longitude=39.280122 \
    --form-string created_at="$NOW" --form-string updated_at="$4" -F "photo=@$5;type=image/jpeg"
}
OK="$TMP/ok.jpg"

call "" health.php;                              check "health check" 200 '"database":"ok"'
login "$SUP_PHONE" "$SUP_PASS"; SUP=$TOKEN;      check "supervisor login" 200 '"role":"supervisor"'
officer "Officer Aaa" "$A_PHONE";                check "create officer A" 200 '"success":true'
A_ID=$(printf '%s' "$BODY" | grep -o '[0-9]*' | tail -1)
officer "Officer Bbb" "$B_PHONE";                check "create officer B" 200 '"success":true'
officer "Officer Aaa" "$A_PHONE";                check "same phone twice rejected" 400 'already has an account'
login "$A_PHONE" test-pass-1; A=$TOKEN;          check "officer login" 200 '"role":"officer"'
login "$B_PHONE" test-pass-1; B=$TOKEN
call "$A" officers.php;                          check "officer cannot manage officers" 403 'not allowed'
call "" traders.php;                             check "no login rejected" 401 'log in'
upload "" "$UUID" 0712345678 "$NOW" "$OK";       check "upload without login rejected" 401 'log in'
upload "$A" "$UUID" 0712345678 "$NOW" "$OK";     check "upload new trader" 200 '"success":true'
upload "$A" "$UUID" 0712345678 "$NOW" "$OK";     check "same record again" 200 '"success":true'
call "$A" traders.php;                           check "still exactly 1 row" 200 '"count":1,'
upload "$A" "$UUID" 0712345678 $((NOW+60000)) "$OK"; check "newer edit accepted" 200 '"success":true'
upload "$A" "$UUID" 0712345678 $((NOW+30000)) "$OK"; check "older edit ignored" 200 '"ignored":true'
upload "$B" "$UUID" 0712345678 $((NOW+90000)) "$OK"; check "B cannot change A's trader" 403 'another officer'
call "$B" traders.php;                           check "B does not see A's trader" 200 '"count":0,'
call "$B" "traders.php?uuid=$UUID";              check "B cannot open A's trader" 404 'Not found'
call "$SUP" "traders.php?uuid=$UUID";            check "supervisor sees A's trader" 200 "\"officer_id\":$A_ID"
call "$A" summary.php;                           check "officer cannot see the summary" 403 'not allowed'
call "$SUP" summary.php;                         check "supervisor summary" 200 '"name":"Officer Aaa"'
call "$SUP" "traders.php?after_id=0";            check "export page has officer names" 200 '"officer_name":"Officer Aaa"'
call "$B" "traders.php?after_id=0";              check "B cannot export A's traders" 200 '"count":0,'
call "" delete.php -d "uuid=$UUID";              check "delete without login rejected" 401 'log in'
call "$B" delete.php -d "uuid=$UUID";            check "B cannot delete A's trader" 403 'another officer'
call "$A" delete.php -d "uuid=$UUID";            check "A deletes own trader" 200 '"success":true'
call "$A" delete.php -d "uuid=$UUID";            check "deleting twice is fine" 200 '"success":true'
call "$SUP" "traders.php?uuid=$UUID";            check "deleted trader is gone" 404 'Not found'
upload "$A" "$(newid)" 0812345678 "$NOW" "$OK";  check "wrong phone rejected" 400 '"phone"'
upload "$A" "$(newid)" 0712345678 "$NOW" "$TMP/fake.jpg"; check "non-JPEG photo rejected" 400 '"photo"'
call "$B" logout.php -X POST;                    check "logout" 200 '"success":true'
call "$B" traders.php;                           check "key is dead after logout" 401 'log in'
call "$SUP" officers.php -d action=set_active -d "id=$A_ID" -d active=0; check "disable officer A" 200 '"success":true'
call "$A" traders.php;                           check "disabled officer is logged out" 401 'log in'
login "$A_PHONE" test-pass-1;                    check "disabled officer cannot log in" 401 'Wrong phone'
for i in 1 2 3 4 5; do login "$B_PHONE" wrong-pass; done; check "wrong password rejected" 401 'Wrong phone'
login "$B_PHONE" test-pass-1;                    check "blocked after 5 wrong passwords" 429 'Too many'

echo "-----"; echo "$PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
