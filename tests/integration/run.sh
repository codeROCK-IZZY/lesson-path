#!/usr/bin/env bash
# End-to-end checks on real WordPress + MariaDB, and the comparison with the naive versions in
# naive.php. Writes eval/reports/integration.json. Requires Docker and PHP with curl.
# Usage: bash tests/integration/run.sh   (KEEP=1 leaves the containers running)
set -euo pipefail
cd "$(dirname "$0")"
PHP="${PHP:-php}"
BASE="http://127.0.0.1:8095"
API="$BASE/wp-json/lesson-path/v1"
# MSYS_NO_PATHCONV stops Git Bash on Windows rewriting "/%postname%/" into a Windows path.
dc() { MSYS_NO_PATHCONV=1 docker compose -p lp-it "$@"; }
wp() { dc run --rm -T cli "$@"; }
fail() { echo "FAIL: $*" >&2; exit 1; }
json() { "$PHP" -r '$d=json_decode(stream_get_contents(STDIN),true); echo '"$1"';'; }
JAR=$(mktemp)
[ -n "${KEEP:-}" ] || trap 'dc down -v >/dev/null 2>&1 || true; rm -f "$JAR"' EXIT

dc up -d db wordpress
for _ in $(seq 1 60); do curl -fs -o /dev/null "$BASE/wp-login.php" 2>/dev/null && break || sleep 2; done
for _ in $(seq 1 30); do wp core is-installed 2>/dev/null && break; wp core install --url="$BASE" --title="Lesson Path" --admin_user=admin --admin_password=admin --admin_email=admin@example.test --skip-email >/dev/null 2>&1 && break || sleep 2; done
wp rewrite structure '/%postname%/' --hard >/dev/null
wp plugin activate lesson-path >/dev/null
IDS=$(wp eval-file wp-content/plugins/lesson-path/tests/integration/seed.php)
COURSE=$(json '$d["course"]' <<<"$IDS"); L1=$(json '$d["lessons"][0]' <<<"$IDS"); L2=$(json '$d["lessons"][1]' <<<"$IDS"); L3=$(json '$d["lessons"][2]' <<<"$IDS")
LATER=$(json '$d["later"]' <<<"$IDS"); BOB=$(json '$d["bob"]' <<<"$IDS")
WPV=$(wp core version)
echo "WordPress $WPV, course $COURSE, lessons $L1 $L2 $L3"

# Log in as the learner and take the REST nonce from the page, as the browser does.
curl -s -c "$JAR" -b "wordpress_test_cookie=WP%20Cookie%20check" -o /dev/null --data "log=ada&pwd=ada-test-password&testcookie=1&wp-submit=Log+In" "$BASE/wp-login.php"
# curl marks HttpOnly cookies with a "#HttpOnly_" prefix; keep those, skip real comments.
COOKIE=$(sed 's/^#HttpOnly_//' "$JAR" | awk '!/^#/ && NF>=7 {printf "%s=%s; ", $6, $7}')
curl -s -b "$JAR" -o /dev/null -X POST -H "X-WP-Nonce: x" "$API/courses/$COURSE/enroll" || true
COURSE_HTML=$(curl -sL -b "$JAR" "$BASE/?p=$COURSE")
NONCE=$(grep -o 'data-nonce="[a-z0-9]*"' <<<"$COURSE_HTML" | head -1 | cut -d'"' -f2)
[ -n "$NONCE" ] || fail "no enrol button / nonce on the course page"
post() { curl -s -b "$JAR" -H "X-WP-Nonce: $NONCE" -H 'Content-Type: application/json' -w '\n%{http_code}' "$@"; }

echo "checks:"
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "$API/courses/$COURSE/enroll")
[ "$CODE" = 401 ] || [ "$CODE" = 403 ] || fail "enrol without nonce returned $CODE"
echo " - a request without the REST nonce is refused ($CODE)"
CODE=$(post -X POST "$API/lessons/$L1/complete" | tail -1)
[ "$CODE" = 403 ] || fail "complete before enrolling returned $CODE"
echo " - lessons can't be completed before enrolling"
post -X POST "$API/courses/$COURSE/enroll" >/dev/null
CODE=$(post -X POST "$API/lessons/$LATER/complete" | tail -1)
[ "$CODE" = 403 ] || fail "dripped lesson returned $CODE"
echo " - a lesson that opens next week is locked"
CODE=$(post -X POST "$API/lessons/$L2/complete" | tail -1)
[ "$CODE" = 409 ] || fail "completing a quiz lesson without the quiz returned $CODE"
echo " - a quiz lesson can't be marked complete without passing the quiz"

# 1. Can a learner find the answers?
LEAKS_OURS=0; LEAKS_NAIVE=0
for L in $L2 $L3; do
  PAGE=$(curl -sL -b "$JAR" "$BASE/?p=$L")
  grep -q 'lp-quiz' <<<"$PAGE" || fail "quiz not rendered on lesson $L"
  REST=$(curl -s -b "$JAR" "$BASE/wp-json/wp/v2/lp_lesson/$L?context=view")
  if grep -qiE '"correct"|data-correct|lp_quiz' <<<"$PAGE$REST"; then LEAKS_OURS=$((LEAKS_OURS+1)); fi
  if grep -q '"correct"' <<<"$(curl -s "$BASE/wp-json/naive/v1/lessons/$L/quiz")"; then LEAKS_NAIVE=$((LEAKS_NAIVE+1)); fi
done
[ "$LEAKS_OURS" = 0 ] || fail "answers visible in the page or REST"
# The leaked answers really are enough to pass.
LEAKED=$(curl -s "$BASE/wp-json/naive/v1/lessons/$L2/quiz" | "$PHP" -r '$q=json_decode(stream_get_contents(STDIN),true); $a=[]; foreach($q["questions"] as $x){$a[$x["id"]]=$x["correct"];} echo json_encode(["answers"=>$a]);')
PASSED_WITH_LEAK=$(post -X POST -d "$LEAKED" "$API/lessons/$L2/quiz" | head -1 | json 'json_encode($d["result"]["passed"])')
echo " - answers recoverable: naive $LEAKS_NAIVE/2 quizzes (and they pass: $PASSED_WITH_LEAK), Lesson Path 0/2"

# A wrong attempt says which questions were wrong, not what was right.
WRONG=$(post -X POST -d '{"answers":{"sum":[0],"abs":[1]}}' "$API/lessons/$L2/quiz" | head -1)
grep -q '"wrong":\["sum","abs"\]' <<<"$WRONG" || fail "wrong attempt feedback: $WRONG"
grep -qv '"correct"' <<<"$WRONG" || fail "feedback leaked answers"
post -X POST "$API/lessons/$L1/complete" >/dev/null

# 2. Forty tabs pass the last quiz at once: one certificate.
N=40
"$PHP" concurrent.php "$API/lessons/$L3/quiz" "$COOKIE" "$NONCE" "$N" '{"answers":{"countif":[1]}}' >/dev/null
CERTS=$(wp db query "SELECT COUNT(*) FROM wp_lp_certificates WHERE user_id=$(wp user get ada --field=ID)" --skip-column-names)
DONE3=$(wp db query "SELECT COUNT(*) FROM wp_lp_progress WHERE lesson_id=$L3" --skip-column-names)
"$PHP" concurrent.php "$BASE/wp-json/naive/v1/courses/$COURSE/certificate" "$COOKIE" "$NONCE" "$N" >/dev/null
NAIVE_CERTS=$(wp db query "SELECT COUNT(*) FROM wp_naive_certs" --skip-column-names)
[ "$CERTS" = 1 ] && [ "$DONE3" = 1 ] || fail "certificates $CERTS, completions $DONE3"
echo " - $N simultaneous final submissions: Lesson Path issued $CERTS certificate ($DONE3 completion); check-then-insert issued $NAIVE_CERTS"

# 3. Certificates: genuine, unguessable, tamper-evident.
CODE_ADA=$(wp db query "SELECT code FROM wp_lp_certificates LIMIT 1" --skip-column-names)
grep -q 'Ada Okafor' <<<"$(curl -s "$API/certificates/$CODE_ADA")" || fail "genuine certificate not verified"
grep -q 'Genuine: Ada Okafor' <<<"$(curl -s "$BASE/verify/?lp_code=$(tr 'A-Z' 'a-z' <<<"$CODE_ADA")")" || fail "verify page"
GUESSES=300; FOUND=0
for i in $(seq 1 $GUESSES); do
  G=$("$PHP" -r '$a="ABCDEFGHJKLMNPQRSTUVWXYZ23456789"; $s=""; for($i=0;$i<20;$i++){$s.=$a[random_int(0,31)];} echo implode("-",str_split($s,5));')
  [ "$(curl -s -o /dev/null -w '%{http_code}' "$API/certificates/$G")" = 200 ] && FOUND=$((FOUND+1))
done
NAIVE_FOUND=0
for i in $(seq 1 60); do
  [ "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/wp-json/naive/v1/certificates/$i")" = 200 ] && NAIVE_FOUND=$((NAIVE_FOUND+1))
done
echo " - guessing: $FOUND of $GUESSES random codes matched; naive sequential ids 1-60 revealed $NAIVE_FOUND certificates (with learner names)"
wp db query "UPDATE wp_lp_certificates SET user_id=$BOB" >/dev/null
wp db query "UPDATE wp_naive_certs SET user_id=$BOB" >/dev/null
TAMPER=$(curl -s -o /dev/null -w '%{http_code}' "$API/certificates/$CODE_ADA")
NAIVE_TAMPER=$(curl -s "$BASE/wp-json/naive/v1/certificates/1")
[ "$TAMPER" = 404 ] || fail "tampered certificate accepted ($TAMPER)"
grep -q 'Bob Mensah' <<<"$NAIVE_TAMPER" && NAIVE_TAMPER_OK=true || NAIVE_TAMPER_OK=false
echo " - a database row edited to name another learner: Lesson Path rejects it; naive shows it as genuine: $NAIVE_TAMPER_OK"

LOG=$(wp eval 'echo file_exists(WP_CONTENT_DIR."/debug.log") ? file_get_contents(WP_CONTENT_DIR."/debug.log") : "";')
[ -z "$LOG" ] || fail "PHP notices: $LOG"

mkdir -p ../../eval/reports
cat > ../../eval/reports/integration.json <<EOF
{"wp": "$WPV",
 "answers_recoverable": {"lesson_path": $LEAKS_OURS, "naive": $LEAKS_NAIVE, "quizzes": 2, "leaked_answers_pass": $PASSED_WITH_LEAK},
 "simultaneous_final_submissions": $N,
 "certificates_issued": {"lesson_path": $CERTS, "check_then_insert": $NAIVE_CERTS},
 "random_code_guesses": {"tried": $GUESSES, "matched": $FOUND},
 "naive_sequential_ids_revealed": $NAIVE_FOUND,
 "tampered_row_accepted": {"lesson_path": false, "naive": $NAIVE_TAMPER_OK}}
EOF
echo "integration: all checks passed"
