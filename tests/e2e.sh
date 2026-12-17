#!/usr/bin/env bash
# End-to-end test of the dashboard and API against PHP's built-in server.
# Run from the repository root: bash tests/e2e.sh
set -euo pipefail

PORT=${PORT:-8765}
B="http://127.0.0.1:$PORT"
export AURORA_DATA_DIR; AURORA_DATA_DIR=$(mktemp -d)
JAR=$(mktemp); JAR2=$(mktemp)
php -S "127.0.0.1:$PORT" -t . >/dev/null 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null; rm -rf "$AURORA_DATA_DIR" "$JAR" "$JAR2"' EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$B/" && break; sleep 0.1; done

fails=0
check() { if [ "$2" = "$3" ]; then echo "  ok   $1"; else echo "  FAIL $1 (got '$2', want '$3')"; fails=$((fails + 1)); fi; }
contains() { if grep -q -- "$3" <<<"$2"; then echo "  ok   $1"; else echo "  FAIL $1 (missing '$3')"; fails=$((fails + 1)); fi; }
page() { curl -s -c "${2:-$JAR}" -b "${2:-$JAR}" "$B/admin/?p=$1"; }
csrf() { page "$1" "${2:-$JAR}" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }
post() { local p=$1 jar=$2; shift 2; curl -s -o /dev/null -c "$jar" -b "$jar" --data-urlencode "csrf=$(csrf "$p" "$jar")" "$@" "$B/admin/?p=$p"; }
flash() { page "$1" "${2:-$JAR}" | grep -o 'role="\(status\|alert\)">[^<]*' | head -1 | sed 's/.*">//'; }
api() { curl -s -H 'Content-Type: application/json' -d "$2" "$B/api/$1.php"; }
PW='Kiruna-Aurora-2027!'

echo "setup"
contains "first visit asks for the setup code" "$(page dashboard)" "Create the superadmin account"
TOKEN=$(tr -d '\n' < "$AURORA_DATA_DIR/setup-token.txt")
post setup "$JAR" -d token=WRONG -d username=owner --data-urlencode "password=$PW" --data-urlencode "password2=$PW"
check "wrong setup code rejected" "$(flash setup)" "The setup code is wrong."
post setup "$JAR" -d "token=$TOKEN" -d username=owner -d password=short -d password2=short
check "weak password rejected" "$(flash setup)" "Use at least 12 characters."
post setup "$JAR" -d "token=$TOKEN" -d username=owner -d name=Owner --data-urlencode "password=$PW" --data-urlencode "password2=$PW"
contains "superadmin created and logged in" "$(page dashboard)" "Superadmin"
check "setup code file removed" "$([ -f "$AURORA_DATA_DIR/setup-token.txt" ] && echo yes || echo no)" "no"

echo "csrf"
curl -s -o /dev/null -c "$JAR" -b "$JAR" -d action=add -d from=krn -d to=icehotel -d price=1 "$B/admin/?p=fares"
check "POST without token rejected" "$(flash fares)" "The form expired. Please try again."

echo "prices"
post fares "$JAR" -d action=add -d from=krn -d to=kiruna-centre -d price=450
post fares "$JAR" -d action=add -d from=kiruna-centre -d to=krn -d price=480
check "reverse route updates the same price" "$(flash fares)" "That route already had a price, so it was updated."
post fares "$JAR" -d action=tariff -d enabled=1 -d start=60 --data-urlencode "perKm=14,5" -d minimum=150
PUB=$(curl -s "$B/api/public.php")
contains "fixed price published" "$PUB" '"krn>kiruna-centre":480'
contains "tariff published with decimal comma" "$PUB" '"perKm":14.5'

echo "coupons"
post coupons "$JAR" -d action=save -d code=winter10 -d type=percent -d value=10 -d maxUses=1 -d active=1
post coupons "$JAR" -d action=save -d code=BIG -d type=fixed -d value=100 -d minFare=500 -d active=1
post coupons "$JAR" -d action=save -d code=WINTER10 -d type=fixed -d value=5 -d active=1
check "duplicate code rejected" "$(flash coupons)" "That code already exists."
check "coupon API accepts a valid code" "$(api coupon '{"code":"winter10"}')" '{"ok":true,"coupon":{"code":"WINTER10","type":"percent","value":10,"minFare":0}}'
check "coupon API reports minimum" "$(api coupon '{"code":"BIG","price":300}')" '{"ok":false,"error":"minimum","min":500}'
check "cross-site POST refused" "$(curl -s -H 'Origin: https://evil.example' -H 'Content-Type: application/json' -d '{}' "$B/api/coupon.php")" '{"ok":false,"error":"origin"}'

echo "bookings"
check "booking accepted" "$(api booking '{"from":"KRN","to":"ICEHOTEL","name":"<b>Anna</b>","phone":"+46 70 123 45 67","coupon":"WINTER10"}')" '{"ok":true}'
check "invalid phone refused" "$(api booking '{"from":"A","to":"B","name":"X","phone":"nope"}')" '{"ok":false,"error":"invalid"}'
check "used-up coupon now refused" "$(api coupon '{"code":"WINTER10"}')" '{"ok":false,"error":"used"}'
BK=$(page bookings)
contains "booking listed with coupon" "$BK" "WINTER10"
contains "customer HTML is escaped" "$BK" "&lt;b&gt;Anna&lt;/b&gt;"

echo "text and banner"
post texts "$JAR" -d action=save -d key=hero.t1 -d "en=Your Kiruna taxi," -d "sv=Din trygga resa," -d de=
post texts "$JAR" -d action=banner -d active=1 -d style=warn -d "en=Book 24h ahead"
PUB=$(curl -s "$B/api/public.php")
contains "changed text published" "$PUB" '"hero.t1":"Your Kiruna taxi,"'
contains "unchanged Swedish default is not stored as an override" "$(cat "$AURORA_DATA_DIR/texts.json")" '"en": "Your Kiruna taxi,"'
contains "banner published" "$PUB" '"en":"Book 24h ahead"'

echo "roles"
post users "$JAR" -d action=add -d username=sara -d role=editor --data-urlencode 'password=Editor-Pass-9981'
post login "$JAR2" -d username=sara --data-urlencode 'password=Editor-Pass-9981'
check "editor can open texts" "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR2" "$B/admin/?p=texts")" "200"
check "editor cannot open prices" "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR2" "$B/admin/?p=fares")" "403"
check "editor cannot open users" "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR2" "$B/admin/?p=users")" "403"
OWNER=$(php -r '$u=json_decode(file_get_contents(getenv("AURORA_DATA_DIR")."/users.json"),true);foreach($u as $x) if($x["username"]==="owner") echo $x["id"];')
post users "$JAR" -d action=role -d "id=$OWNER" -d role=admin
check "last superadmin cannot be demoted" "$(flash users)" "You cannot remove or demote the last superadmin."

echo "two-factor"
post account "$JAR" -d action=2fa-start
SECRET=$(page account | grep -o 'class="secret">[^<]*' | sed 's/.*>//; s/ //g')
CODE=$(php -r 'require "app/lib/auth.php"; echo totp_code($argv[1], intdiv(time(), 30));' "$SECRET")
post account "$JAR" -d action=2fa-confirm -d "code=$CODE"
check "2FA enabled" "$(flash account)" "Two-factor login is on. You need a code from your app at every login."
curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "csrf=$(csrf dashboard)" "$B/admin/?p=logout"
post login "$JAR" -d username=owner --data-urlencode "password=$PW"
contains "password alone is not enough" "$(page dashboard)" "Two-factor code"
post login "$JAR" -d "code=$CODE"
contains "an already used code is refused" "$(page dashboard)" "Two-factor code"

echo "lockout"
J3=$(mktemp)
for i in 1 2 3 4 5; do post login "$J3" -d username=sara -d "password=wrong$i"; done
post login "$J3" -d username=sara --data-urlencode 'password=Editor-Pass-9981'
contains "locked after 5 failures, even with the right password" "$(flash login "$J3")" "Too many failed attempts"
rm -f "$J3"

echo
if [ "$fails" -gt 0 ]; then echo "$fails failed"; exit 1; fi
echo "all passed"
