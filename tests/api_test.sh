#!/usr/bin/env bash
# Automatic checks for the backend API. Works against XAMPP or AWS.
# Usage: ./api_test.sh http://localhost/machinga/ change-me-123
#        ./api_test.sh https://3-120-45-67.sslip.io/machinga/ <API_KEY>
set -u
BASE="${1:-http://localhost/machinga/}"; BASE="${BASE%/}/"
KEY="${2:-change-me-123}"
TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
echo '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCABAAEADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDLooorhPqwooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigD/9k=' | base64 -d > "$TMP/ok.jpg"     # tiny real JPEG
echo "not an image" > "$TMP/fake.jpg"
UUID=$(cat /proc/sys/kernel/random/uuid 2>/dev/null || uuidgen | tr 'A-Z' 'a-z')
NOW=$(( $(date +%s) * 1000 ))
PASS=0; FAIL=0

check() { # name, expected HTTP code, actual code, body, required text
  if [ "$3" = "$2" ] && printf '%s' "$4" | grep -q -- "$5"; then
    echo "PASS  $1"; PASS=$((PASS+1))
  else
    echo "FAIL  $1 (expected $2 + '$5', got $3: $4)"; FAIL=$((FAIL+1))
  fi
}

upload() { # key, phone, updated_at, photo file
  curl -s -w '\n%{http_code}' -H "X-API-KEY: $1" \
    --form-string uuid="$UUID" --form-string full_name="Test Trader" --form-string phone="$2" \
    --form-string gender=Female --form-string business_type=Food --form-string market_area=Kariakoo \
    --form-string daily_capital=50000 --form-string registration_date="$NOW" \
    --form-string latitude=-6.816234 --form-string longitude=39.280122 \
    --form-string created_at="$NOW" --form-string updated_at="$3" \
    -F "photo=@$4;type=image/jpeg" "${BASE}upload.php"
}

run() { OUT=$("$@"); CODE=$(printf '%s' "$OUT" | tail -n1); BODY=$(printf '%s' "$OUT" | sed '$d'); }

run curl -s -w '\n%{http_code}' "${BASE}health.php";       check "health check"            200 "$CODE" "$BODY" '"database":"ok"'
run upload "$KEY" 0712345678 "$NOW" "$TMP/ok.jpg";        check "upload new trader"       200 "$CODE" "$BODY" '"success":true'
run upload "$KEY" 0712345678 "$NOW" "$TMP/ok.jpg";        check "same record again"       200 "$CODE" "$BODY" '"success":true'
run curl -s -w '\n%{http_code}' -H "X-API-KEY: $KEY" "${BASE}traders.php?limit=500"
COUNT=$(printf '%s' "$BODY" | grep -o "$UUID" | wc -l | tr -d ' ')
check "still exactly 1 row"     200 "$CODE" "rows=$COUNT" 'rows=1'
run upload "$KEY" 0712345678 $((NOW+60000)) "$TMP/ok.jpg"; check "newer edit accepted"     200 "$CODE" "$BODY" '"success":true'
run upload "$KEY" 0712345678 $((NOW+30000)) "$TMP/ok.jpg"; check "older edit ignored"      200 "$CODE" "$BODY" '"ignored":true'
run upload wrong-key 0712345678 "$NOW" "$TMP/ok.jpg";      check "wrong API key rejected"  401 "$CODE" "$BODY" 'API key'
run upload "$KEY" 0812345678 "$NOW" "$TMP/ok.jpg";        check "wrong phone rejected"    400 "$CODE" "$BODY" '"phone"'
run upload "$KEY" 0712345678 "$NOW" "$TMP/fake.jpg";      check "non-JPEG photo rejected" 400 "$CODE" "$BODY" '"photo"'

echo "-----"; echo "$PASS passed, $FAIL failed (test record uuid: $UUID)"
[ "$FAIL" -eq 0 ]
