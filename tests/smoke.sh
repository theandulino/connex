#!/usr/bin/env bash
# =============================================================================
#  CONNEX smoke test — runs on every pull request (.github/workflows/check.yml)
#  and locally:  bash tests/smoke.sh
#
#  1. php -l on every PHP file, bash -n on every shell script
#  2. starts the PHP dev server with an empty database (temp folder)
#  3. creates an admin (with 2FA), a teacher and students in two Lehrgänge
#  4. opens every page as guest, student, teacher and admin and checks the answer
#  5. checks the most important rules: Lehrgänge kept apart, reports, warnings
#  6. fails on any PHP error, warning or notice in the server log
# =============================================================================
set -uo pipefail
cd "$(dirname "$0")/.."

PORT="${PORT:-8199}"
B="http://127.0.0.1:$PORT"
T="$(mktemp -d)"
FAIL=0
ok()   { echo "  ✔ $*"; }
bad()  { echo "  ✘ $*"; FAIL=1; }
step() { echo; echo "== $*"; }

step "Syntax"
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || bad "$out"
done < <(find web bin tests -name '*.php' -print0)
for f in install.sh start-local.sh bin/*.sh tests/*.sh; do
    bash -n "$f" || bad "bash -n $f"
done
[ "$FAIL" = 0 ] && ok "alle Dateien"

step "Server starten"
mkdir -p "$T/data" "$T/c"
APP_URL="$B" DATA_DIR="$T/data" APP_DEBUG=1 \
    php -d display_errors=0 -d log_errors=1 -d error_log="$T/php-errors.log" -d error_reporting=-1 \
    -S "127.0.0.1:$PORT" -t web router.php >"$T/server.log" 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null; rm -rf "$T"' EXIT
for _ in $(seq 1 30); do curl -s -o /dev/null "$B/" && break; sleep 0.2; done
curl -s -o /dev/null "$B/" && ok "läuft auf $B" || { bad "Server startet nicht"; cat "$T/server.log"; exit 1; }

# --- helpers ---
jar()  { echo "$T/c/$1"; }
get()  { curl -s -b "$(jar "$1")" -c "$(jar "$1")" "$B$2"; }
code() { curl -s -o /dev/null -w '%{http_code}' -b "$(jar "$1")" -c "$(jar "$1")" "$B$2"; }
csrf() { get "$1" /account/login/ | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }
csrf_in() { get "$1" "$2" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }
post() { local who=$1 path=$2; shift 2; local tok; tok=$(csrf_in "$who" /home/); [ -n "$tok" ] || tok=$(csrf "$who");
         curl -s -o /dev/null -w '%{http_code}' -b "$(jar "$who")" -c "$(jar "$who")" --data-urlencode "_csrf=$tok" "$@" "$B$path"; }
sql()  { php -r '$d = new PDO("sqlite:" . $argv[1]); foreach ($d->query($argv[2], PDO::FETCH_NUM) ?: [] as $r) echo implode("|", $r), "\n";' "$T/data/connex.sqlite" "$1"; }
php_in_app() { (cd web && DATA_DIR="$T/data" php -r '$_SERVER["REQUEST_METHOD"] = "GET"; require "includes/bootstrap.php"; '"$1"); }
register() { local tok; tok=$(csrf "$1"); curl -s -o /dev/null -b "$(jar "$1")" -c "$(jar "$1")" --data-urlencode "_csrf=$tok" \
             --data-urlencode "display_name=$2" -d "username=$1&class_name=$3&email=&password=geheim123&password2=geheim123&terms=1" "$B/account/register/"; }
expect() { # expect "label" "haystack" "needle" [present=1|absent=0]
    if [ "${4:-1}" = 1 ]; then grep -qF -- "$3" <<<"$2" && ok "$1" || bad "$1 (erwartet: $3)"
    else grep -qF -- "$3" <<<"$2" && bad "$1 (darf nicht: $3)" || ok "$1"; fi
}

step "Konten"
register admin "Ada Admin" ""
php_in_app 'set_setting("classes", "1A\n2A");'
register anna "Anna Eins" 1A
register ben "Ben Zwei" 2A
register tom "Tom Lehrer" -
sql "UPDATE users SET role = 'teacher' WHERE username = 'tom'" >/dev/null
php_in_app 'q_exec("UPDATE users SET totp_secret = ? WHERE username = ?", [totp_seal(totp_new_secret()), "admin"]);'
[ "$(sql "SELECT COUNT(*) FROM users")" -ge 4 ] && ok "4 Konten (Admin, 2 Schüler:innen, Lehrkraft)" || bad "Konten fehlen"
[ "$(sql "SELECT role FROM users WHERE username = 'admin'")" = admin ] && ok "erstes Konto ist Admin" || bad "erstes Konto ist kein Admin"
register admin2 "Zweiter Admin" -
sql "UPDATE users SET role = 'admin' WHERE username = 'admin2'" >/dev/null
[ "$(code admin2 /home/app/admin/)" = 200 ] && ok "Admin-Bereich ohne 2FA (Pflicht ist aus)" || bad "Admin ohne 2FA kommt nicht in die Administration"
php_in_app 'set_setting("admin_2fa_required", "1");'
[ "$(code admin2 /home/app/admin/)" = 303 ] && ok "mit 2FA-Pflicht: Weiterleitung zur Einrichtung" || bad "2FA-Pflicht greift nicht"
php_in_app 'set_setting("admin_2fa_required", "0");'
sql "DELETE FROM users WHERE username = 'admin2'" >/dev/null

step "Lehrgänge"
r=$(post admin /home/app/admin/lehrgaenge/ -d "do=save&enabled=1&name_1=1. Lehrgang&from_1=&to_1=&name_2=2. Lehrgang&from_2=&to_2=&name_3=3. Lehrgang&from_3=&to_3=&name_4=4. Lehrgang&from_4=&to_4=" \
    --data-urlencode "class[1A]=1" --data-urlencode "class[2A]=2")
[ "$r" = 303 ] && ok "gespeichert" || bad "Lehrgänge speichern: HTTP $r"
post anna /home/ -d "do=post" --data-urlencode "body=Hallo aus dem ersten Lehrgang" >/dev/null
post ben /home/ -d "do=post" --data-urlencode "body=Hallo aus dem zweiten Lehrgang" >/dev/null
post tom /home/ -d "do=post&course=0" --data-urlencode "body=Hallo an alle" >/dev/null
feed=$(get anna /home/)
expect "Anna sieht ihren Lehrgang" "$feed" "Hallo aus dem ersten Lehrgang"
expect "Anna sieht Beiträge für alle" "$feed" "Hallo an alle"
expect "Anna sieht den anderen Lehrgang nicht" "$feed" "Hallo aus dem zweiten Lehrgang" 0
expect "Lehrkraft sieht alles" "$(get tom /home/)" "Hallo aus dem zweiten Lehrgang"
BP=$(sql "SELECT id FROM posts WHERE body LIKE '%zweiten%'")
expect "Direktlink auf fremden Lehrgang gesperrt" "$(get anna "/home/?post=$BP")" "Hallo aus dem zweiten Lehrgang" 0
expect "Profil aus fremdem Lehrgang gesperrt" "$(get anna '/home/app/mylbs/profile/?u=ben')" "Profil nicht gefunden"
post anna /home/app/mylbs/settings/ -d "do=profile&display_name=Anna Eins&class_name=2A&bio=&email=&avatar_color=%238f0c2e&theme=system&nav_style=glass" >/dev/null
[ "$(sql "SELECT class_name FROM users WHERE username = 'anna'")" = 1A ] && ok "Klassenwechsel in anderen Lehrgang abgelehnt" || bad "Klassenwechsel in anderen Lehrgang war möglich"
php_in_app 'set_setting("announcement_c2", "Morgen Exkursion für LG2");'
expect "Lehrgangs-Banner beim eigenen Lehrgang" "$(get ben /home/app/)" "Morgen Exkursion für LG2"
expect "Lehrgangs-Banner nicht beim anderen" "$(get anna /home/app/)" "Morgen Exkursion für LG2" 0

step "Meldungen, Wortfilter, Verwarnung"
TP=$(sql "SELECT id FROM posts WHERE body = 'Hallo an alle'")
post ben /home/ -d "do=comment&post=$TP" --data-urlencode "body=Du bist ein 4rschl0ch" >/dev/null
[ "$(sql "SELECT COUNT(*) FROM reports WHERE reporter_id IS NULL AND kind = 'comment'")" = 1 ] && ok "Wortfilter meldet automatisch" || bad "Wortfilter hat nicht gemeldet"
expect "Kommentar aus anderem Lehrgang unsichtbar" "$(get anna /home/)" "rschl0ch" 0
post anna /account/report/ -d "k=post&id=$TP&back=/home/&reason=spam" >/dev/null
[ "$(sql "SELECT COUNT(*) FROM reports WHERE reporter_id IS NOT NULL")" = 1 ] && ok "Melden" || bad "Melden hat nicht funktioniert"
post admin /home/app/admin/overview/ -d "do=sanction&user=2&kind=warn&reason=chat" --data-urlencode "message=Bitte freundlich bleiben" >/dev/null
expect "Verwarnung erscheint als Popup" "$(get anna /home/)" "Bitte freundlich bleiben"
post anna /account/notice/ -d "back=/home/" >/dev/null
expect "Popup nach „Verstanden“ weg" "$(get anna /home/)" "sanction-overlay" 0

step "Noten"
post tom /home/app/bewertung/ -d "do=create&class_name=1A&subject=Mathematik&mode=grades" >/dev/null
GB=$(sql "SELECT id FROM gradebooks WHERE class_name = '1A'")
[ -n "$GB" ] && ok "Notenbuch angelegt" || bad "Notenbuch fehlt"
post tom /home/app/bewertung/ -d "gb=$GB&do=add_item&category=test&title=Test 1&day=2026-12-01&factor=1" >/dev/null
post tom /home/app/bewertung/ -d "gb=$GB&do=add_item&category=ma&title=Mitarbeit KW 48&day=2026-12-02&factor=1" >/dev/null
I1=$(sql "SELECT id FROM grade_items WHERE title = 'Test 1'"); I2=$(sql "SELECT id FROM grade_items WHERE title = 'Mitarbeit KW 48'")
ANNA=$(sql "SELECT id FROM users WHERE username = 'anna'")
post tom /home/app/bewertung/ -d "gb=$GB&do=save_item&item=$I1" --data-urlencode "v[$ANNA]=2" --data-urlencode "c[$ANNA]=Gut gemacht" >/dev/null
post tom /home/app/bewertung/ -d "gb=$GB&do=save_student&student=$ANNA" --data-urlencode "v[$I2]=o+" >/dev/null
[ "$(sql "SELECT value FROM grade_entries WHERE item_id = $I1 AND user_id = $ANNA")" = 2 ] && ok "Listenbewertung gespeichert" || bad "Listenbewertung fehlt"
[ "$(sql "SELECT value FROM grade_entries WHERE item_id = $I2 AND user_id = $ANNA")" = "o+" ] && ok "Mitarbeit o+ gespeichert" || bad "o+ nicht gespeichert"
mine=$(get anna "/home/app/bewertung/?gb=$GB")
expect "Schülerin sieht ihre Note" "$mine" "Gut gemacht"
expect "Gesamtnote 2 (Test 2, Mitarbeit o+ = 2)" "$mine" "2,00 → Gut (2)"
expect "Notenkalkulator da" "$mine" "data-gradecalc"
[ "$(code ben "/home/app/bewertung/?gb=$GB")" = 303 ] && ok "andere Klasse sieht das Notenbuch nicht" || bad "andere Klasse kommt ins Notenbuch"
[ "$(code anna "/home/app/bewertung/?gb=$GB&settings=1")" != 200 ] || expect "Schülerin kann nicht bearbeiten" "$(get anna "/home/app/bewertung/?gb=$GB&settings=1")" "Notenspiegel" 0
for p in "?gb=$GB" "?gb=$GB&item=$I1" "?gb=$GB&student=$ANNA" "?gb=$GB&settings=1" "?gb=$GB&print=1"; do
    c=$(code tom "/home/app/bewertung/$p"); [ "$c" = 200 ] && ok "Lehrkraft $p" || bad "Lehrkraft $p = $c"
done
csv=$(get tom "/home/app/bewertung/?gb=$GB&export=csv"); expect "Excel-Export" "$csv" '"Anna Eins";1A;2;o+;2,00;2'

step "Alle Seiten"
PAGES="/ /home/ /home/app/ /home/app/assets/ /home/app/brett/ /home/app/lernhilfe/ /home/app/termine/ /home/app/karteikarten/
/home/app/books/ /home/app/bewertung/ /home/app/arbeitsblaetter/ /home/app/speiseplan/ /home/app/noten/ /home/app/timer/ /home/app/mylbs/
/home/app/mylbs/friends/ /home/app/mylbs/friends/add/ /home/app/mylbs/friends/chat/ /home/app/mylbs/settings/
/home/app/mylbs/mylessons/ /home/app/mylbs/profile/?u=tom /assets/lesson-material/class/ /help/ /help/neu/ /install/
/legal/ /legal/impressum/ /legal/datenschutz/ /legal/terms-of-service/ /legal/verantwortliche/ /account/feedback/
/home/app/admin/ /home/app/admin/overview/ /home/app/admin/overview/?tab=reports /home/app/admin/overview/?tab=feedback
/home/app/admin/overview/?tab=posts /home/app/admin/overview/?tab=log /home/app/admin/overview/?edit=2
/home/app/admin/settings/ /home/app/admin/lehrgaenge/ /home/app/admin/statistik/ /api/me.php /widgets/news-data.php"
for who in guest anna tom admin; do
    failed=""
    for p in $PAGES; do
        c=$(code "$who" "$p")
        case "$c" in 200|303|403) ;; *) failed="$failed $p=$c" ;; esac
    done
    [ -z "$failed" ] && ok "$who: alle Seiten" || bad "$who:$failed"
done
for p in /account/login/ /account/register/ /account/forgot-password/; do
    c=$(code fresh "$p"); [ "$c" = 200 ] && ok "$p" || bad "$p = $c"
done
[ "$(code guest /includes/config.php)" = 404 ] && ok "includes/ gesperrt" || bad "includes/ ist erreichbar"
[ "$(code guest /data/connex.sqlite)" = 404 ] && ok "data/ gesperrt" || bad "data/ ist erreichbar"

step "PHP-Fehler"
if [ -s "$T/php-errors.log" ]; then
    bad "Fehler im PHP-Log:"; sed 's/^/      /' "$T/php-errors.log" | head -40
else
    ok "keine"
fi

echo
if [ "$FAIL" = 0 ]; then echo "✔ Alles in Ordnung"; else echo "✘ Fehler gefunden"; fi
exit "$FAIL"
