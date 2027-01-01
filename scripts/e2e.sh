#!/bin/bash

# Runs the built plugin in a real WordPress, against a stand-in for the InternetData API, and drives
# every area through HTTP the way a visitor would: sign-in, sign-up, password resets, comments, pages
# and their browser check, contact forms and a WooCommerce checkout, country rules both ways, geo
# redirects, an order's billing country, the allowlist, each way of reading the visitor's address,
# each plan, failing open and closed, a fault inside the plugin, and the answer cache. Then the plugin
# directory's own Plugin Check over it, and an uninstall.
#
#   ./scripts/e2e.sh [--php 8.2] [--wp 7.2.0] [--woocommerce <version>] [--cf7 <version>]
#                    [--fluentform <version>] [--keep]
#
# The plugins it tests beside are wordpress.org's current releases, unless a version is named: the
# oldest WordPress the plugin supports needs ones as old as itself.
#
# Visitors are named in X-Forwarded-For from a container on the same private network, which the
# plugin's automatic setting believes, as it would from a load balancer. Needs docker; the plugins it
# tests against come from wordpress.org.

set -euo pipefail

cd "$(dirname "$0")/.."

php="8.2"
wpv="7.2.0"
woocommerce=()
cf7=()
fluentform=()
keep=n
while [ $# -gt 0 ] ; do
    case "$1" in
        --php) php="$2"; shift 2 ;;
        --wp) wpv="$2"; shift 2 ;;
        --woocommerce) woocommerce=(--version="$2"); shift 2 ;;
        --cf7) cf7=(--version="$2"); shift 2 ;;
        --fluentform) fluentform=(--version="$2"); shift 2 ;;
        --keep) keep=y; shift ;;
        *) echo "usage: e2e.sh [--php 8.2] [--wp 7.2.0] [--woocommerce <version>] [--cf7 <version>]" \
            "[--fluentform <version>] [--keep]" >&2; exit 1 ;;
    esac
done

MARIADB_IMAGE="mariadb:11.8.9"
WP_IMAGE="wordpress:${wpv}-php${php}-apache"
CLI_IMAGE="wordpress:cli-2.12.0-php${php}"

# What the stand-in API answers for each: tests/e2e/stub.php.
VPN=45.83.91.1 # a VPN and hosting, in Sweden
TOR=185.220.101.1 # Tor and hosting, in Germany
RESPROXY=5.6.7.8 # a residential proxy seen twice, in Germany
GOOGLEBOT=66.249.66.1 # Google's crawler, hosting, in the US
YANDEXBOT=5.255.253.1 # Yandex's crawler, outside the published ranges, in Russia
CLEAN=81.2.69.142 # a home connection in Germany
GOOGLEBOT_AGENT='Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
FRENCH=90.0.0.1 # a home connection in France
AMERICAN=24.48.0.1 # a home connection in the US
MESSAGE="which this site does not allow"
COUNTRY="not available in your country"

./scripts/build.sh --no-zip

run="inetd-e2e-$$"
failures=0
function cleanup() {
    if [ "$keep" = y ] ; then
        echo "kept: network ${run}, containers ${run}-{db,stub,wp,cli} and their anonymous volumes, volume ${run}"
        return
    fi
    # -v takes each container's anonymous volumes with it: the MariaDB image's data dir and the
    # wordpress:cli image's /var/www/html, which the stub does not mount over.
    docker rm -fv "${run}-db" "${run}-stub" "${run}-wp" "${run}-cli" > /dev/null 2>&1 || true
    docker volume rm "$run" > /dev/null 2>&1 || true
    docker network rm "$run" > /dev/null 2>&1 || true
}
trap cleanup EXIT

docker network create "$run" > /dev/null
docker volume create "$run" > /dev/null
docker run -d --name "${run}-db" --network "$run" --network-alias db \
    -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wp -e MARIADB_USER=wp -e MARIADB_PASSWORD=wp \
    "$MARIADB_IMAGE" > /dev/null
docker run -d --name "${run}-stub" --network "$run" --network-alias stub -v "${PWD}/tests/e2e:/stub:ro" -w /stub \
    --user 0:0 --entrypoint php "$CLI_IMAGE" -S 0.0.0.0:80 stub.php > /dev/null
docker run -d --name "${run}-wp" --network "$run" --network-alias wp -v "${run}:/var/www/html" \
    -v "${PWD}/dist/internetdata:/var/www/html/wp-content/plugins/internetdata:ro" \
    -e WORDPRESS_DB_HOST=db -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD=wp -e WORDPRESS_DB_NAME=wp \
    "$WP_IMAGE" > /dev/null
docker run -d --name "${run}-cli" --network "$run" --user 33:33 -e HOME=/tmp -v "${run}:/var/www/html" \
    -v "${PWD}/dist/internetdata:/var/www/html/wp-content/plugins/internetdata:ro" \
    -e WORDPRESS_DB_HOST=db -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD=wp -e WORDPRESS_DB_NAME=wp \
    --entrypoint sleep "$CLI_IMAGE" infinity > /dev/null

function wp() {
    docker exec "${run}-cli" wp --path=/var/www/html "$@"
}

# A request as a visitor at an address, printing the status line, the headers and the body.
function visit() {
    local ip="$1"
    shift
    docker exec "${run}-cli" curl -sS -i --max-time 30 -H "X-Forwarded-For: ${ip}" "$@"
}

function settings() {
    wp option update internetdata_settings "$1" --format=json > /dev/null
}

function check() {
    local name="$1" got="$2" want="$3"
    if grep -qE -- "$want" <<< "$got" ; then
        echo "  ok    ${name}"
    else
        echo "  FAIL  ${name}: wanted /${want}/" >&2
        head -c 1500 <<< "$got" | sed 's/^/        /' >&2
        failures=$((failures + 1))
    fi
}

function check_not() {
    local name="$1" got="$2" unwanted="$3"
    if grep -qE -- "$unwanted" <<< "$got" ; then
        echo "  FAIL  ${name}: did not want /${unwanted}/" >&2
        head -c 1500 <<< "$got" | sed 's/^/        /' >&2
        failures=$((failures + 1))
    else
        echo "  ok    ${name}"
    fi
}

function lookups() {
    docker exec "${run}-stub" sh -c "grep -c ' /$1 ' /tmp/stub.log || true"
}

# Runs a line of PHP in every request from here on, as another plugin's would: inject <name> <line>. Each has a
# file of its own, since OPcache runs an overwritten one as it was for 2 seconds.
function inject() {
    docker exec "${run}-cli" sh -c 'printf "%s\n" "<?php" "$2" > "/var/www/html/wp-content/mu-plugins/e2e-$1.php"' sh "$1" "$2"
}
function eject() {
    docker exec "${run}-cli" rm "/var/www/html/wp-content/mu-plugins/e2e-$1.php"
}
# Throws from whatever hook it is given to.
fault="static fn () => throw new Error('broken on purpose')"

# The settings for one area on, every other off.
function areas() {
    printf '{"%s":{"action":"%s","signals":null}}' "$1" "$2"
}

echo "==> WordPress ${wpv} on PHP ${php}"
for _ in $(seq 1 60) ; do
    if docker exec "${run}-cli" test -f /var/www/html/wp-config.php && wp db check > /dev/null 2>&1 ; then
        break
    fi
    sleep 2
done
# The image's Apache rewrites REMOTE_ADDR from X-Forwarded-For itself (mod_remoteip, trusting private
# ranges), which would leave the plugin's own reading of the header untested.
docker exec "${run}-wp" sh -c 'a2disconf -q remoteip && apache2ctl -k graceful' > /dev/null 2>&1
# Before the install: it loads a page to test pretty permalinks, that page spawns WP-Cron, and cron
# would update an older WordPress to the newest in the middle of the run.
wp config set AUTOMATIC_UPDATER_DISABLED true --raw --type=constant > /dev/null
wp config set DISABLE_WP_CRON true --raw --type=constant > /dev/null
wp core install --url=http://wp --title=E2E --admin_user=admin --admin_password=correct-horse \
    --admin_email=admin@example.com --skip-email > /dev/null
wp config set INTERNETDATA_BASE_URL http://stub --type=constant > /dev/null
wp rewrite structure '/%postname%/' > /dev/null
wp option update users_can_register 1 > /dev/null
wp plugin activate internetdata > /dev/null
# WordPress refuses a second comment from one address within 15 seconds, and every visitor here
# reaches it from the one container; and the site has no mail to send through.
docker exec "${run}-cli" sh -c "mkdir -p /var/www/html/wp-content/mu-plugins && printf '%s\\n' '<?php' \
    \"add_filter('comment_flood_filter', '__return_false');\" \"add_filter('pre_wp_mail', '__return_true');\" \
    > /var/www/html/wp-content/mu-plugins/e2e.php"

echo "==> activation"
check "the activity table exists" "$(wp db query "SHOW TABLES LIKE 'wp_internetdata_activity'" --skip-column-names)" "wp_internetdata_activity"
check "the purge is scheduled" "$(wp cron event list --fields=hook --format=csv)" "internetdata_purge_activity"
# A creation that fails, here dbDelta handed no query, leaves the schema unrecorded, so the next
# request makes the table.
wp db query "DROP TABLE wp_internetdata_activity"
wp option delete internetdata_schema > /dev/null
docker exec "${run}-cli" sh -c "printf '%s\\n' '<?php' \"add_filter('dbdelta_create_queries', '__return_empty_array');\" \
    > /var/www/html/wp-content/mu-plugins/e2e-nodelta.php"
wp eval 'echo "ran";' > /dev/null
check "a table that failed to create leaves the schema unrecorded" "$(wp option get internetdata_schema 2>/dev/null || true)" "^$"
docker exec "${run}-cli" rm /var/www/html/wp-content/mu-plugins/e2e-nodelta.php
wp eval 'echo "ran";' > /dev/null
check "  ... so the next request makes it" "$(wp db query "SHOW TABLES LIKE 'wp_internetdata_activity'" --skip-column-names)" "wp_internetdata_activity"
check "a site with nothing set checks nothing" "$(visit "$TOR" http://wp/)" "^HTTP/1.1 200"

echo "==> sign-in, with no key"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"admins_sign_in\":true}"
out="$(visit "$TOR" http://wp/wp-login.php -d 'log=admin&pwd=wrong&wp-submit=Log+In')"
check "a Tor visitor's wrong password is refused with the message" "$out" "$MESSAGE"
out="$(visit "$CLEAN" http://wp/wp-login.php -d 'log=admin&pwd=wrong&wp-submit=Log+In')"
check_not "a clean visitor gets WordPress's own answer" "$out" "$MESSAGE"
check "  ... which says the password was wrong" "$out" "incorrect"
out="$(visit "$TOR" http://wp/wp-login.php -d 'log=admin&pwd=correct-horse&wp-submit=Log+In')"
check "an administrator signs in through Tor" "$out" "^Location: http://wp/wp-admin/"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"admins_sign_in\":false}"
out="$(visit "$TOR" http://wp/wp-login.php -d 'log=admin&pwd=correct-horse&wp-submit=Log+In')"
check "with the exemption off, so is the administrator" "$out" "$MESSAGE"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login log),\"admins_sign_in\":false}"
out="$(visit "$TOR" http://wp/wp-login.php -d 'log=someone&pwd=wrong&wp-submit=Log+In')"
check_not "Log only refuses nobody" "$out" "$MESSAGE"
check "  ... and records the attempt" "$(wp db query "SELECT area, action, signals, detail FROM wp_internetdata_activity WHERE action='log'" --skip-column-names)" "login.log.tor.someone"

echo "==> what a site with no key answers"
settings "{\"signals\":[\"country\"],\"countries\":\"no, SE\",\"areas\":$(areas login block)}"
out="$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check "a listed country, with the country's message" "$out" "$COUNTRY"
check_not "  ... letting the rest through" "$(visit "$CLEAN" http://wp/wp-login.php -d 'log=x&pwd=y')" "your country"
settings "{\"signals\":[\"hosting\"],\"areas\":$(areas login block)}"
out="$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check_not "hosting cannot be blocked without a paid plan" "$out" "$MESSAGE"
check "  ... and the settings say so" "$(wp option get internetdata_diagnostics --format=json)" '"gaps":\{"signals":\["hosting"\]'
wp option delete internetdata_diagnostics > /dev/null
settings "{\"signals\":[\"vpn\"],\"areas\":$(areas login block)}"
out="$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check_not "VPNs cannot be blocked without a paid plan" "$out" "$MESSAGE"
check "  ... and the settings say so" "$(wp option get internetdata_diagnostics --format=json)" '"gaps":\{"signals":\["vpn"\]'
# Before WooCommerce, whose activation sends the next admin page to its own setup.
wp option update internetdata_api_key free-key > /dev/null
visit "$CLEAN" -c /tmp/inetd-admin http://wp/wp-login.php -d 'log=admin&pwd=correct-horse&wp-submit=Log+In' > /dev/null
out="$(visit "$CLEAN" -b /tmp/inetd-admin 'http://wp/wp-admin/options-general.php?page=internetdata')"
check "a free-plan key's account card names the plan as the API does" "$out" "Connected, on the Free plan\\."
check "  ... and counts its quota as a paid plan's" "$out" "37 of 600 checks used this period, which resets on "
check "  ... and offers more signals on a paid plan" "$out" "Upgrade for more signals"
out="$(visit 81.2.69.160 -b /tmp/inetd-admin 'http://wp/wp-admin/options-general.php?page=internetdata')"
check "the settings page sends the administrator's address nowhere" "$(lookups 81.2.69.160)" "^0$"
url="$(grep -o 'href="[^"]*internetdata_check=[^"]*"' <<< "$out" | head -1 | sed 's/^href="//; s/"$//; s/&#038;/\&/g')"
visit 81.2.69.160 -b /tmp/inetd-admin "$url" > /dev/null
check "  ... until they click to check it" "$(lookups 81.2.69.160)" "^1$"
wp option update internetdata_api_key quota-spent > /dev/null
visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In' > /dev/null
out="$(visit "$CLEAN" -b /tmp/inetd-admin 'http://wp/wp-admin/options-general.php?page=internetdata')"
check "a free-plan key past its quota counts it spent" "$out" "600 of 600 checks used this period"
check "  ... and its notice says the organization's quota is used up" "$out" "notice-error\"><p>InternetData: your organization&#039;s quota is used up, so visitors are let through unchecked until it resets"
check_not "  ... naming no overage cap" "$out" "overage cap"
wp option delete internetdata_api_key > /dev/null

echo "==> country rules"
settings "{\"signals\":[\"country\"],\"countries\":\"DE, FR\",\"countries_mode\":\"allow\",\"areas\":$(areas login block)}"
check_not "allowing only listed countries lets Germany in" "$(visit "$CLEAN" http://wp/wp-login.php -d 'log=x&pwd=y')" "$COUNTRY"
check_not "  ... and France" "$(visit "$FRENCH" http://wp/wp-login.php -d 'log=x&pwd=y')" "$COUNTRY"
check "  ... and refuses the US" "$(visit "$AMERICAN" http://wp/wp-login.php -d 'log=x&pwd=y')" "$COUNTRY"
check "  ... and Sweden" "$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y')" "$COUNTRY"
check "  ... recording the country refused" "$(wp db query "SELECT area, action, signals, country FROM wp_internetdata_activity WHERE ip='${AMERICAN}'" --skip-column-names)" "login.block.country.US"
settings "{\"signals\":[\"country\"],\"countries\":\"US\",\"areas\":$(areas pages block),\"pages_scope\":\"site\"}"
check "blocking a country refuses its visitors a page" "$(visit "$AMERICAN" http://wp/hello-world/)" "^HTTP/1.1 403"
check "  ... saying why" "$(visit "$AMERICAN" http://wp/hello-world/)" "$COUNTRY"
check "  ... where others are served" "$(visit "$FRENCH" http://wp/hello-world/)" "^HTTP/1.1 200"

echo "==> new accounts and password resets"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas register block)}"
out="$(visit "$TOR" 'http://wp/wp-login.php?action=register' -d 'user_login=newbie&user_email=newbie@example.com&wp-submit=Register')"
check "registration refuses a Tor visitor" "$out" "$MESSAGE"
check "  ... and makes no account" "$(wp user list --field=user_login)" "^admin$"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas lostpassword block)}"
out="$(visit "$TOR" 'http://wp/wp-login.php?action=lostpassword' -d 'user_login=admin&wp-submit=Get+New+Password')"
check "a password reset is refused" "$out" "$MESSAGE"

echo "==> comments"
post="$(wp post list --post_type=post --field=ID | head -1)"
function comment() {
    visit "$1" http://wp/wp-comments-post.php -d "comment_post_ID=${post}&author=Someone&email=someone@example.com&comment=Hello+from+$2"
}
settings "{\"signals\":[\"tor\"],\"areas\":$(areas comment hold)}"
comment "$TOR" hold > /dev/null
check "Hold for moderation holds it" "$(wp comment list --status=hold --field=comment_content)" "Hello from hold"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas comment spam)}"
comment "$TOR" spam > /dev/null
check "Mark as spam marks it" "$(wp comment list --status=spam --field=comment_content)" "Hello from spam"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas comment block)}"
out="$(comment "$TOR" block)"
check "Block refuses it with a 403" "$out" "^HTTP/1.1 403"
check "  ... and the message" "$out" "$MESSAGE"
comment "$CLEAN" clean > /dev/null
check "a clean visitor's comment is untouched" "$(wp comment list --field=comment_content)" "Hello from clean"

echo "==> pages"
settings "{\"signals\":[\"tor\",\"hosting\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\"}"
out="$(visit "$TOR" http://wp/)"
check "the whole site refuses a Tor visitor" "$out" "^HTTP/1.1 403"
check "  ... uncacheable" "$out" "^Cache-Control: no-cache, must-revalidate, max-age=0"
out="$(visit "$CLEAN" http://wp/)"
check "and serves a clean one" "$out" "^HTTP/1.1 200"
check "  ... with the browser check for a cached copy" "$out" "internetdata-check-js"
out="$(visit "$GOOGLEBOT" http://wp/)"
check "Googlebot is never refused, though its network is hosting" "$out" "^HTTP/1.1 200"
# Only a paid answer says whose bot an address is.
wp option update internetdata_api_key max-key > /dev/null
settings "{\"signals\":[\"country\"],\"countries\":\"RU\",\"areas\":$(areas pages block),\"pages_scope\":\"site\"}"
out="$(visit "$YANDEXBOT" http://wp/)"
check "a search engine's crawler its operator vouches for is never refused, though its country is" "$out" "^HTTP/1.1 200"
check "  ... and logged nowhere" "$(wp db query "SELECT COUNT(*) FROM wp_internetdata_activity WHERE ip='${YANDEXBOT}'" --skip-column-names)" "^0$"
stub_log="$(docker exec "${run}-stub" cat /tmp/stub.log)"
check "a lookup carries no user agent while no area blocks forged crawlers" "$stub_log" " /${YANDEXBOT} max-key"
check_not "  ... none at all" "$stub_log" " ua="
settings "{\"signals\":[\"spoofed\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\"}"
out="$(visit "$CLEAN" http://wp/ -A "$GOOGLEBOT_AGENT")"
check "Forged crawlers refuses a client posing as Googlebot" "$out" "^HTTP/1.1 403"
check "  ... saying so" "$out" "posing as a crawler"
check "  ... having sent its user agent" "$(docker exec "${run}-stub" cat /tmp/stub.log)" " /${CLEAN} max-key ua=Mozilla"
check "  ... where a browser from that address is served" "$(visit "$CLEAN" http://wp/ -A 'Mozilla/5.0 Firefox/145.0')" "^HTTP/1.1 200"
before="$(lookups "$CLEAN")"
for i in 1 2 3 4 5; do
    visit "$CLEAN" http://wp/ -A "Mozilla/5.0 Firefox/14${i}.0" > /dev/null
done
check "  ... and no browser's user agent costs a lookup" "$(lookups "$CLEAN")" "^${before}$"
codes=""
for i in 1 2 3 4 5 6 7 8; do
    codes+="$(visit "$CLEAN" http://wp/ -A "${GOOGLEBOT_AGENT} ${i}" -o /dev/null -w '%{http_code}')"
done
check "  ... while every crawler the address claims is refused" "$codes" "^(403){8}$"
check "  ... at most four of them carried by a lookup" \
    "$(docker exec "${run}-stub" sh -c "grep -c ' /${CLEAN} max-key ua=' /tmp/stub.log || true")" "^4$"
# Of a burst, the SDK counts each agent before the plugin does. Taking the plugin's count away leaves the two as a burst does.
wp eval "(new \\InternetData\\WordPress\\Store())->set('agents_' . md5('${CLEAN}'), null, 1);" > /dev/null
check "  ... and so is one the SDK withheld, with no verdict kept on the others" \
    "$(visit "$CLEAN" http://wp/ -A "${GOOGLEBOT_AGENT} 9")" "^HTTP/1.1 403"
padded="$(printf 'x%.0s' {1..1100}) ${GOOGLEBOT_AGENT}"
check "  ... or whose name is past what the SDK reads" "$(visit 81.2.69.161 http://wp/ -A "$padded")" "^HTTP/1.1 403"
check "  ... or hides behind another name" "$(visit 81.2.69.163 http://wp/ -A "x-bot ${padded}")" "^HTTP/1.1 403"
check "  ... but not Googlebot itself" "$(visit "$GOOGLEBOT" http://wp/ -A "$padded")" "^HTTP/1.1 200"
# The byte is written in the container, since docker passes an argument on as UTF-8.
check "  ... and one byte that is no UTF-8 hides no name" "$(docker exec "${run}-cli" sh -c \
    'curl -sS -i -H "X-Forwarded-For: 81.2.69.164" -A "$(printf "Googlebot/2.1 \\377")" http://wp/')" "^HTTP/1.1 403"
check "  ... nor do angle brackets" "$(visit 81.2.69.165 http://wp/ -A 'Mozilla/5.0 <Googlebot/2.1>')" "^HTTP/1.1 403"
inject rule "add_filter('internetdata_condition', static fn () => [['isVpn' => true]]);"
check "  ... where a site's own rule without forged crawlers has the last word" "$(visit 81.2.69.166 http://wp/ -A "$padded")" "^HTTP/1.1 200"
eject rule
inject rule-list "add_filter('internetdata_condition', static fn () => [['userAgent' => ['verdict' => ['spoofed']]]]);"
check "  ... and one that asks for them its own way does too" "$(visit 81.2.69.167 http://wp/ -A "$padded")" "^HTTP/1.1 403"
eject rule-list
inject rule-agent "add_filter('internetdata_condition', static fn () => [['userAgent' => ['agent' => 'Googlebot', 'verdict' => 'spoofed']]]);"
check "  ... or by the crawler's name" "$(visit 81.2.69.168 http://wp/ -A "x-bot ${padded}")" "^HTTP/1.1 403"
eject rule-agent
inject rule-other "add_filter('internetdata_condition', static fn () => [['userAgent' => ['agent' => 'GPTBot', 'verdict' => 'spoofed']]]);"
codes=""
for i in 1 2 3 4 5; do
    codes+="$(visit 81.2.69.172 http://wp/ -A "GPTBot/1.${i}" -o /dev/null -w '%{http_code}')"
done
check "  ... whichever crawler that is, a fifth that no lookup carried included" "$codes" "^(403){5}$"
eject rule-other
settings "{\"signals\":[\"spoofed\"],\"areas\":$(areas login block)}"
check "  ... a name past the cut taking no verdict away from the one before it" \
    "$(visit "$YANDEXBOT" http://wp/wp-login.php -d 'log=x&pwd=y' -A "Googlebot/2.1 $(printf 'x%.0s' {1..1100}) bot")" "posing as a crawler"
settings "{\"signals\":[\"spoofed\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\"}"
for i in a b c d e; do
    codes="$(visit 81.2.69.162 http://wp/ -A "${i}-monitor-bot" -o /dev/null -w '%{http_code}')"
done
check "  ... nor a fifth honest bot from one address" "$codes" "^200$"
check "  ... while a forged Googlebot after it is refused" "$(visit 81.2.69.162 http://wp/ -A "$GOOGLEBOT_AGENT")" "^HTTP/1.1 403"
check_not "  ... and no plan is said to lack the check" "$(wp option get internetdata_diagnostics --format=json)" '"spoofed"'
inject short "add_filter('internetdata_cache_ttl', static fn () => 0);"
codes=""
for i in 1 2 3 4 5 6; do
    [ "$i" != 5 ] || sleep 2
    codes+="$(visit "$FRENCH" http://wp/ -A "${GOOGLEBOT_AGENT} ${i}" -o /dev/null -w '%{http_code}')"
done
check "  ... and refused as long where the site keeps no answers" "$codes" "^(403){6}$"
eject short
wp option delete internetdata_api_key > /dev/null
settings "{\"signals\":[\"tor\",\"hosting\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\"}"
out="$(visit "$TOR" http://wp/wp-json/internetdata/v1/check -H 'Content-Type: application/json' -d '{"path":"/"}')"
check "the browser check refuses a Tor visitor" "$out" '"blocked":true'
check "  ... uncached" "$out" "^Cache-Control: no-store, private"
out="$(visit "$CLEAN" http://wp/wp-json/internetdata/v1/check -H 'Content-Type: application/json' -d '{"path":"/"}')"
check "  ... and lets a clean one through" "$out" '"blocked":false'
settings "{\"signals\":[\"tor\"],\"areas\":$(areas pages block),\"pages_scope\":\"selected\",\"pages_paths\":\"/sample-page\"}"
check "only the chosen path is refused" "$(visit "$TOR" http://wp/sample-page/)" "^HTTP/1.1 403"
check "  ... and the rest is served" "$(visit "$TOR" http://wp/hello-world/)" "^HTTP/1.1 200"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas pages block),\"pages_scope\":\"selected\",\"pages_post_types\":[\"post\"]}"
check "a chosen post type is refused" "$(visit "$TOR" http://wp/hello-world/)" "^HTTP/1.1 403"
check "  ... and through the browser check" "$(visit "$TOR" http://wp/wp-json/internetdata/v1/check -H 'Content-Type: application/json' -d '{"path":"/hello-world/"}')" '"blocked":true'
check "  ... where a page is not" "$(visit "$TOR" http://wp/sample-page/)" "^HTTP/1.1 200"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\",\"pages_redirect\":\"http://wp/sample-page/\"}"
out="$(visit "$TOR" http://wp/hello-world/)"
check "a refusal can redirect" "$out" "^Location: http://wp/sample-page/"
check "  ... to a page that is itself never refused" "$(visit "$TOR" http://wp/sample-page/)" "^HTTP/1.1 200"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\",\"pages_uncached\":true}"
out="$(visit "$CLEAN" http://wp/)"
check "kept out of the cache, a page is served uncached" "$out" "^Cache-Control: no-cache"
check_not "  ... with no browser check" "$out" "internetdata-check-js"

echo "==> geo redirects"
geo='FR https://example.fr/\nUS, CA http://wp/sample-page/'
settings "{\"signals\":[],\"areas\":$(areas pages block),\"pages_scope\":\"site\",\"pages_geo\":\"${geo}\"}"
out="$(visit "$FRENCH" http://wp/hello-world/)"
check "a French visitor is sent to the French site" "$out" "^Location: https://example.fr/"
check "  ... uncached" "$out" "^Cache-Control: no-cache"
check "an American one to the page for the US" "$(visit "$AMERICAN" http://wp/hello-world/)" "^Location: http://wp/sample-page/"
check "  ... which is served to them, not sent on again" "$(visit "$AMERICAN" http://wp/sample-page/)" "^HTTP/1.1 200"
check "a visitor from a country no rule lists stays" "$(visit "$CLEAN" http://wp/hello-world/)" "^HTTP/1.1 200"
check "Googlebot is never sent anywhere, though it crawls from the US" "$(visit "$GOOGLEBOT" http://wp/hello-world/)" "^HTTP/1.1 200"
out="$(visit "$FRENCH" http://wp/wp-json/internetdata/v1/check -H 'Content-Type: application/json' -d '{"path":"/hello-world/"}')"
check "the browser check sends a cached page's visitor on" "$out" '"redirect":"https:\\/\\/example.fr\\/"'
check "  ... without refusing them" "$out" '"blocked":false'
settings "{\"signals\":[],\"areas\":$(areas pages block),\"pages_scope\":\"site\",\"pages_geo\":\"RU https://example.ru/\"}"
wp option update internetdata_api_key max-key > /dev/null
check "a search engine's crawler its operator vouches for is never sent anywhere either" "$(visit "$YANDEXBOT" http://wp/hello-world/)" "^HTTP/1.1 200"
wp option delete internetdata_api_key > /dev/null
settings "{\"signals\":[\"tor\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\",\"pages_geo\":\"DE https://example.de/\"}"
check "a visitor the area refuses is refused, not sent on" "$(visit "$TOR" http://wp/hello-world/)" "^HTTP/1.1 403"
check "  ... while one it lets through is sent" "$(visit "$CLEAN" http://wp/hello-world/)" "^Location: https://example.de/"
settings "{\"signals\":[],\"areas\":$(areas pages log),\"pages_scope\":\"site\",\"pages_geo\":\"${geo}\"}"
check "Log only sends nobody" "$(visit "$FRENCH" http://wp/sample-page/)" "^HTTP/1.1 200"
check "  ... and records who it would have sent" "$(wp db query "SELECT area, action, signals, country FROM wp_internetdata_activity WHERE ip='${FRENCH}' AND action='log'" --skip-column-names)" "pages.log.geo.FR"

echo "==> the allowlist"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"allowlist\":\"185.220.101.0/24 # relay operators\"}"
check_not "a block on the allowlist is let through" "$(visit "$TOR" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"allowlist\":\"AS60729\"}"
check_not "so is a network by its AS number" "$(visit "$TOR" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"

echo "==> the visitor's address"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block)}"
out="$(docker exec "${run}-cli" curl -sS -i -H "X-Forwarded-For: ${TOR}" -H "CF-Connecting-IP: ${CLEAN}" http://wp/wp-login.php -d 'log=x&pwd=y')"
check "a CF-Connecting-IP the site's own proxy passed on is not believed" "$out" "$MESSAGE"
check "  ... and the settings say so to an administrator whose own request carries one" \
    "$(visit "$CLEAN" -b /tmp/inetd-admin -H "CF-Connecting-IP: ${TOR}" 'http://wp/wp-admin/options-general.php?page=internetdata')" \
    "which the plugin does not believe, since it came through ${CLEAN}"
check "  ... on the dashboard too, which an administrator sees without looking for it" \
    "$(visit "$CLEAN" -b /tmp/inetd-admin -H "CF-Connecting-IP: ${TOR}" 'http://wp/wp-admin/index.php')" \
    "InternetData: Your request carried CF-Connecting-IP"
check_not "  ... and not where the request has none" "$(visit "$CLEAN" -b /tmp/inetd-admin 'http://wp/wp-admin/index.php')" \
    "Your request carried CF-Connecting-IP"
inject filter "add_filter('internetdata_client_ip', static fn () => '${FRENCH}');"
check_not "  ... nor where the site's own filter names the visitor" \
    "$(visit "$CLEAN" -b /tmp/inetd-admin -H "CF-Connecting-IP: ${TOR}" 'http://wp/wp-admin/index.php')" \
    "Your request carried CF-Connecting-IP"
eject filter
inject balancer "\$_SERVER['REMOTE_ADDR'] = '${CLEAN}';"
check "a load balancer that connects from a public address is to be named as a proxy" \
    "$(visit "$CLEAN" -b /tmp/inetd-admin -H "CF-Connecting-IP: ${TOR}" 'http://wp/wp-admin/index.php')" \
    "since it came from ${CLEAN} .* to Behind another proxy, CDN or load balancer"
check "  ... in the settings too, where the choice is made" \
    "$(visit "$CLEAN" -b /tmp/inetd-admin -H "CF-Connecting-IP: ${TOR}" 'http://wp/wp-admin/options-general.php?page=internetdata')" \
    "since it came from ${CLEAN} .* to Behind another proxy, CDN or load balancer"
eject balancer
inject ttl "add_filter('internetdata_cache_ttl', static fn () => 0);"
check "a cache of no seconds stops no check" "$(visit "$TOR" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
eject ttl
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"proxy\":\"direct\"}"
check_not "Direct ignores X-Forwarded-For" "$(visit "$TOR" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"proxy\":\"cloudflare\"}"
out="$(docker exec "${run}-cli" curl -sS -i -H "CF-Connecting-IP: ${TOR}" http://wp/wp-login.php -d 'log=x&pwd=y')"
check "Cloudflare reads CF-Connecting-IP" "$out" "$MESSAGE"
check_not "  ... and not X-Forwarded-For" "$(visit "$TOR" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"proxy\":\"custom\",\"proxy_header\":\"X-Real-IP\",\"proxy_trusted\":\"\"}"
out="$(docker exec "${run}-cli" curl -sS -i -H "X-Real-IP: ${TOR}" http://wp/wp-login.php -d 'log=x&pwd=y')"
check "another proxy's header is believed from the private network" "$out" "$MESSAGE"
check "  ... and an X-Forwarded-For a visitor wrote is not read then" "$(docker exec "${run}-cli" \
    curl -sS -i -H "X-Forwarded-For: ${CLEAN}" -H "X-Real-IP: ${TOR}" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
real_ip() {
    docker exec "${run}-cli" curl -sS -i -b /tmp/inetd-admin -H "X-Real-IP: ${CLEAN}" "$@"
}
alone="Your own proxy names visitors in X-Real-IP"
check_not "  ... nor does the dashboard warn of one" "$(real_ip http://wp/wp-admin/index.php)" "$alone"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block)}"
check "a proxy that sets X-Real-IP alone is named on the dashboard, since a visitor can write the other header" \
    "$(real_ip http://wp/wp-admin/index.php)" "InternetData: ${alone}"
check "  ... and in the settings" "$(real_ip 'http://wp/wp-admin/options-general.php?page=internetdata')" "$alone"
check_not "  ... but not one that sets both" "$(real_ip -H "X-Forwarded-For: ${CLEAN}" http://wp/wp-admin/index.php)" "$alone"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"proxy\":\"custom\",\"proxy_header\":\"X-Forwarded-For\",\"proxy_trusted\":\"\"}"
check "  ... still, where the other header is chosen by hand" "$(real_ip http://wp/wp-admin/index.php)" "InternetData: ${alone}"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block)}"
inject own "add_filter('internetdata_client_ip', static fn (\$ip, array \$server) => \$server['HTTP_X_REAL_IP'] ?? \$ip, 10, 2);"
check_not "  ... nor where the site's own filter reads the address" "$(real_ip http://wp/wp-admin/index.php)" "$alone"
check_not "  ... which settles Cloudflare's header too, though it names whom the settings do" \
    "$(visit "$CLEAN" -b /tmp/inetd-admin -H "CF-Connecting-IP: ${TOR}" -H "X-Real-IP: ${CLEAN}" 'http://wp/wp-admin/index.php')" \
    "Your request carried CF-Connecting-IP"
eject own
inject own-agent "add_filter('internetdata_client_ip', static fn (\$ip, array \$server) => str_contains(\$server['HTTP_USER_AGENT'], 'ByAgent') ? '${TOR}' : \$ip, 10, 2);"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block)}"
check "a site's own filter is given the visitor's user agent too" \
    "$(visit "$CLEAN" http://wp/wp-login.php -d 'log=x&pwd=y' -A 'ByAgent/1.0')" "$MESSAGE"
eject own-agent
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block)}"
out="$(docker exec "${run}-cli" curl -sS -i -H "X-Forwarded-For: ${TOR}, ${CLEAN}" http://wp/wp-login.php -d 'log=x&pwd=y')"
check_not "X-Forwarded-For is read from the right" "$out" "$MESSAGE"

# Before WooCommerce, whose activation sends the next admin page to its own setup.
echo "==> a fault inside the plugin"
inject lookup "add_filter('internetdata_cache_ttl', ${fault});"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"fail_closed\":false}"
out="$(visit 81.2.69.170 http://wp/wp-login.php -d 'log=admin&pwd=secret-word&wp-submit=Log+In')"
check "one in the lookup lets the visitor through to WordPress's own answer" "$out" "incorrect"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"fail_closed\":true}"
out="$(visit 81.2.69.171 http://wp/wp-login.php -d 'log=admin&pwd=secret-word&wp-submit=Log+In')"
check "  ... or refuses them where failed checks do" "$out" "check your connection just now"
check "  ... and the settings keep why" "$(wp option get internetdata_diagnostics --format=json)" '"kind":"server_error","message":"broken on purpose"'
log="$(docker logs "${run}-wp" 2>&1)"
check "  ... as PHP's error log does, once a minute" "$(grep -c '\[internetdata\] error: a check failed inside the plugin: Error: broken on purpose' <<< "$log")" '^1$'
check_not "  ... with no trace, which would hold the visitor's password" "$log" "secret-word"
eject lookup
# The address is read before the lookup, and by the pages area on its own. Here the reason can't be kept either.
wp option delete internetdata_diagnostics > /dev/null
wp db query "DELETE FROM wp_internetdata_activity" > /dev/null
inject address "add_filter('internetdata_client_ip', ${fault}); add_filter('pre_update_option_internetdata_diagnostics', ${fault});"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\",\"fail_closed\":false}"
check "one in reading the address lets the visitor see a page" "$(visit "$CLEAN" http://wp/)" "^HTTP/1.1 200"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas pages block),\"pages_scope\":\"site\",\"fail_closed\":true}"
check "  ... or refuses them where failed checks do" "$(visit "$CLEAN" http://wp/)" "check your connection just now"
eject address
out="$(visit "$CLEAN" -b /tmp/inetd-admin 'http://wp/wp-admin/options-general.php?page=internetdata&tab=activity')"
check "  ... recorded with no address" "$out" "Unknown address"
check_not "  ... and none to allow" "$out" "action=internetdata_allow"
# What the plugin keeps after an answer is no part of it: a stale note to clear, with nowhere to write.
wp option update internetdata_diagnostics "{\"lookup\":{\"kind\":\"network\",\"message\":\"gone\",\"at\":$(($(date +%s) - 600))}}" --format=json > /dev/null
wp transient delete internetdata_fault_logged > /dev/null
inject notes "add_filter('pre_update_option_internetdata_diagnostics', ${fault});"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"fail_closed\":true}"
out="$(visit "$CLEAN" http://wp/wp-login.php -d 'log=admin&pwd=wrong&wp-submit=Log+In')"
check "one after the answer lets a clean visitor through even where failed checks refuse" "$out" "incorrect"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"fail_closed\":false}"
check "  ... and lets no Tor visitor through where they don't" "$(visit "$TOR" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
check "  ... and PHP's error log says what broke" "$(docker logs "${run}-wp" 2>&1)" "\[internetdata\] error: a check could not keep what it found: Error: broken on purpose"
eject notes
wp option delete internetdata_diagnostics > /dev/null
out="$(visit "$CLEAN" -b /tmp/inetd-admin 'http://wp/wp-admin/options-general.php?page=internetdata&tab=activity')"
url="$(grep -o 'href="[^"]*action=internetdata_allow[^"]*"' <<< "$out" | head -1 | sed 's/^href="//; s/"$//; s/&#038;/\&/g')"
check "a row's Allow link puts its address on the allowlist" "$(visit "$CLEAN" -b /tmp/inetd-admin "$url")" "^Location: .*=allowed"
check_not "  ... and one naming no address claims nothing" \
    "$(visit "$CLEAN" -b /tmp/inetd-admin "$(sed 's/ip=[^&]*/ip=nonsense/' <<< "$url")")" "^Location: .*=allowed"

echo "==> contact forms"
# Contact Form 7 needs PHP 8.3 from 6.2, so a leg below it tests 6.1's last release.
if [ ${#cf7[@]} -eq 0 ] && [ "$(printf '%s\n' 8.3 "$php" | sort -V | head -1)" != 8.3 ] ; then
    cf7=(--version=6.1.7)
fi
wp plugin install contact-form-7 "${cf7[@]}" --activate > /dev/null
form="$(wp post list --post_type=wpcf7_contact_form --field=ID | head -1)"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas forms block)}"
out="$(visit "$TOR" "http://wp/wp-json/contact-form-7/v1/contact-forms/${form}/feedback" \
    -F "_wpcf7=${form}" -F "_wpcf7_unit_tag=wpcf7-f${form}-o1" -F 'your-name=Someone' \
    -F 'your-email=someone@example.com' -F 'your-subject=Hi' -F 'your-message=Hello')"
check "Contact Form 7 refuses a Tor visitor as spam" "$out" '"status":"spam"'
out="$(visit "$CLEAN" "http://wp/wp-json/contact-form-7/v1/contact-forms/${form}/feedback" \
    -F "_wpcf7=${form}" -F "_wpcf7_unit_tag=wpcf7-f${form}-o1" -F 'your-name=Someone' \
    -F 'your-email=someone@example.com' -F 'your-subject=Hi' -F 'your-message=Hello')"
check_not "  ... and not a clean one" "$out" '"status":"spam"'
wp plugin install wpforms-lite --activate > /dev/null
check "WPForms still applies the filter the plugin hooks" \
    "$(docker exec "${run}-cli" grep -rh "wpforms_process_initial_errors" /var/www/html/wp-content/plugins/wpforms-lite/includes/class-process.php)" \
    "apply_filters\( 'wpforms_process_initial_errors', \\\$this->errors, \\\$this->form_data \)"
out="$(docker exec "${run}-cli" sh -c "HTTP_X_FORWARDED_FOR=${TOR} REMOTE_ADDR=10.0.0.2 wp --path=/var/www/html eval 'echo wp_json_encode(apply_filters(\"wpforms_process_initial_errors\", [], [\"id\" => 7, \"settings\" => [\"form_title\" => \"Contact\"]]));'")"
check "  ... and WPForms then shows the form's error" "$out" '"7":\{"header":".*'"$MESSAGE"
# paypal <address> <request> <the field that names the form>: what a form's PayPal button sends before the form itself.
function paypal() {
    visit "$1" "http://wp/wp-admin/admin-ajax.php?action=$2" -d "$3" "${@:4}"
}
wpf="$(wp post create --post_type=wpforms --post_status=publish --post_title=Subscribe \
    --post_content='{"settings":{"form_title":"Subscribe"}}' --porcelain)"
for step in create_order create_subscription subscription_processor_create ; do
    step="wpforms_paypal_commerce_${step}"
    check "WPForms refuses a Tor visitor before PayPal is asked: ${step}" "$(paypal "$TOR" "$step" "wpforms[id]=${wpf}")" '"success":false,"data":".*'"$MESSAGE"
    check "  ... and answers a clean one itself" "$(paypal "$CLEAN" "$step" "wpforms[id]=${wpf}")" 'You are not allowed to perform this action'
done
check "  ... logging the form by its name" "$(wp db query "SELECT detail FROM $(wp db prefix)internetdata_activity WHERE area = 'forms' ORDER BY id DESC LIMIT 1" --skip-column-names)" '^Subscribe$'
# PayPal bills a subscription once it's approved, so a buyer who passed keeps their entry from any network. WPForms and
# Formidable are stood in for where they would ask PayPal for the subscription.
inject subscription "foreach (['wpforms_paypal_commerce' => 'id', 'frm_paypal' => 'subscriptionID'] as \$who => \$key) { add_action(\"wp_ajax_nopriv_{\$who}_create_subscription\", static fn () => wp_send_json_success([\$key => 'I-PASSED']), 5); }"
# wpforms_entry <the subscription its PayPal field holds> [taken], sent by a Tor visitor, or taken by WPForms.
function wpforms_entry() {
    local then='echo wp_json_encode(apply_filters("wpforms_process_initial_errors", [], $form));'
    if [ "${2:-}" = taken ] ; then
        then='do_action("wpforms_process_complete", [], $_POST["wpforms"], $form, 0);'
    fi
    docker exec -e "HTTP_X_FORWARDED_FOR=${TOR}" -e REMOTE_ADDR=10.0.0.2 "${run}-cli" wp --path=/var/www/html eval "
        \$form = ['id' => ${wpf}, 'fields' => [3 => ['id' => 3, 'type' => 'paypal-commerce'], 4 => ['id' => 4, 'type' => 'text']]];
        \$_POST['wpforms'] = ['fields' => ['$1' === 'I-ELSEWHERE' ? 4 : 3 => ['subscriptionID' => '$1' === 'I-ELSEWHERE' ? 'I-PASSED' : '$1']]];
        ${then}"
}
check "a clean buyer's subscription is WPForms' to make" "$(paypal "$CLEAN" wpforms_paypal_commerce_create_subscription "wpforms[id]=${wpf}")" '"id":"I-PASSED"'
check "  ... and their entry is taken from Tor too" "$(wpforms_entry I-PASSED)" '^\[\]$'
check "  ... and one with another subscription isn't" "$(wpforms_entry I-OTHER)" "$MESSAGE"
check "  ... nor one that has it in another field" "$(wpforms_entry I-ELSEWHERE)" "$MESSAGE"
wpforms_entry I-PASSED taken
check "  ... nor a second one, once theirs is taken" "$(wpforms_entry I-PASSED)" "$MESSAGE"
# Fluent Forms needs WordPress 6.5 from 6.2.18, so a leg below it tests 6.2.17.
if [ ${#fluentform[@]} -eq 0 ] && [ "$(printf '%s\n' 6.5 "$wpv" | sort -V | head -1)" != 6.5 ] ; then
    fluentform=(--version=6.2.17)
fi
wp plugin install fluentform "${fluentform[@]}" --activate > /dev/null
ff_table="$(wp db prefix)fluentform_submissions"
ff="$(wp db query "SELECT id FROM $(wp db prefix)fluentform_forms WHERE title = 'Contact Form Demo'" --skip-column-names)"
ff_data='names[first_name]=Someone&email=someone@example.com&subject=Hi&message=Hello'
out="$(visit "$TOR" http://wp/wp-admin/admin-ajax.php -d action=fluentform_submit -d "form_id=${ff}" \
    --data-urlencode "data=${ff_data}")"
check "Fluent Forms refuses a Tor visitor with the site's message" "$out" '"_internetdata":".*'"$MESSAGE"
out="$(visit "$CLEAN" http://wp/wp-admin/admin-ajax.php -d action=fluentform_submit -d "form_id=${ff}" \
    --data-urlencode "data=${ff_data}")"
check "  ... and takes a clean one" "$out" '"success":true'
check "  ... storing only the clean one" "$(wp db query "SELECT COUNT(*) FROM ${ff_table}" --skip-column-names)" '^1$'

# The three below come one at a time, since WP-CLI's 128 MB don't hold them all beside WooCommerce.
wp plugin deactivate contact-form-7 wpforms-lite fluentform > /dev/null
wp plugin install forminator --activate > /dev/null
# Its submissions are of a form made as its own editor makes one, the nonce a visitor's.
fm="$(wp eval '
    $field = ["id" => "text-1", "element_id" => "text-1", "form_id" => "wrapper-1", "type" => "text", "cols" => 12, "field_label" => "Name"];
    foreach (["contact-us-sales" => "Contact us (Sales)", "members" => "Members"] as $slug => $name) {
        $settings = ["formName" => $name, "store" => true, "form-expire" => "no_expire"] + ($slug === "members" ? ["form-type" => "login"] : []);
        echo Forminator_API::add_form($slug, [["wrapper_id" => "wrapper-1", "fields" => [$field]]], $settings), " ";
    }')"
read -r fm fm_login <<< "$fm"
# forminator <address> [<form>]
function forminator() {
    local nonce form="${2:-$fm}"
    nonce="$(wp eval "echo wp_create_nonce('forminator_submit_form${form}');")"
    visit "$1" http://wp/wp-admin/admin-ajax.php -d action=forminator_submit_form_custom-forms -d "form_id=${form}" \
        -d "forminator_nonce=${nonce}" -d 'text-1=Someone' -d page_id=1
}
check "Forminator refuses a Tor visitor with the site's message" "$(forminator "$TOR")" "\"message\":\".*${MESSAGE}"
check "  ... and takes a clean one" "$(forminator "$CLEAN")" '"success":true'
check "  ... storing only the clean one" "$(wp eval "echo count(Forminator_API::get_entries(${fm}));")" '^1$'
check "  ... and logging the form by its name" "$(wp db query "SELECT detail FROM $(wp db prefix)internetdata_activity WHERE area = 'forms' ORDER BY id DESC LIMIT 1" --skip-column-names)" '^Contact us \(Sales\)$'
check_not "  ... and leaves a sign-in form to the sign-in area" "$(forminator "$TOR" "$fm_login")" "${MESSAGE}"

wp plugin deactivate forminator > /dev/null

# Ninja Forms needs WordPress 7.0 from 3.16, so a leg below it tests 3.7.3.
ninjaforms=()
if [ "$(printf '%s\n' 7.0 "$wpv" | sort -V | head -1)" != 7.0 ] ; then
    ninjaforms=(--version=3.7.3)
fi
wp plugin install ninja-forms "${ninjaforms[@]}" --activate > /dev/null
nf="$(wp db query "SELECT id FROM $(wp db prefix)nf3_forms ORDER BY id LIMIT 1" --skip-column-names)"
function ninja() {
    local nonce fields
    nonce="$(wp eval 'echo wp_create_nonce("ninja_forms_display_nonce_1");')"
    fields="$(wp eval "
        \$fields = [];
        foreach (Ninja_Forms()->form(${nf})->get_fields() as \$field) {
            \$value = ['email' => 'someone@example.com', 'submit' => ''][\$field->get_setting('type')] ?? 'Someone';
            \$fields[\$field->get_id()] = ['id' => \$field->get_id(), 'value' => \$value];
        }
        echo wp_json_encode(['id' => '${nf}', 'fields' => \$fields, 'settings' => (object) [], 'extra' => (object) []]);")"
    visit "$1" http://wp/wp-admin/admin-ajax.php -d action=nf_ajax_submit -d "security=${nonce}" -d nonce_ts=1 \
        --data-urlencode "formData=${fields}"
}
check "Ninja Forms refuses a Tor visitor with the site's message" "$(ninja "$TOR")" "\"errors\":\{\"form\":\{\"internetdata\":\".*${MESSAGE}"
check "  ... and takes a clean one" "$(ninja "$CLEAN")" '"errors":\[\]'
check "  ... storing only the clean one" "$(wp post list --post_type=nf_sub --format=count)" '^1$'

wp plugin deactivate ninja-forms > /dev/null

wp plugin install formidable --activate > /dev/null
frm="$(wp eval '
    FrmAppController::install();
    $form = FrmForm::create(["name" => "Contact", "description" => "", "status" => "published", "form_key" => "vpnd-contact"]);
    $field = FrmField::create(["form_id" => $form, "type" => "text", "name" => "Name", "field_key" => "vpnd-name", "required" => 0]);
    $page = wp_insert_post(["post_type" => "page", "post_status" => "publish", "post_title" => "Contact us", "post_name" => "frm-contact", "post_content" => "[formidable id=$form]"]);
    echo "$form $field";' | tail -1)"
read -r frm_form frm_field <<< "$frm"
# After an activation it sends the first admin request, admin-ajax.php's too, to its setup wizard.
wp transient set frm_activation_redirect no > /dev/null
# formidable <address> [<curl option>...], which can name somebody else: Formidable drops an entry sent twice in a minute.
function formidable() {
    local ip="$1"
    shift
    visit "$ip" http://wp/frm-contact/ -d frm_action=create -d "form_id=${frm_form}" -d item_key= -d "item_meta[${frm_field}]=Someone" -d 'item_meta[0]=' "$@"
}
check "Formidable Forms refuses a Tor visitor with the site's message" "$(formidable "$TOR")" "${MESSAGE}"
check_not "  ... and not a clean one" "$(formidable "$CLEAN")" "${MESSAGE}"
check "  ... storing only the clean one" "$(wp db query "SELECT COUNT(*) FROM $(wp db prefix)frm_items" --skip-column-names)" '^1$'
for step in frm_paypal_create_order frm_paypal_create_subscription ; do
    check "  ... and a Tor visitor before PayPal is asked: ${step}" "$(paypal "$TOR" "$step" "form_id=${frm_form}")" '"success":false,"data":".*'"$MESSAGE"
    if [ "$step" = frm_paypal_create_order ] ; then
        check "  ... whose clean one it answers itself, for want of a nonce" "$(paypal "$CLEAN" "$step" "form_id=${frm_form}")" '^HTTP/1.1 403'
    fi
done
check "a clean buyer's subscription is Formidable's to make" "$(paypal "$CLEAN" frm_paypal_create_subscription "form_id=${frm_form}")" '"subscriptionID":"I-PASSED"'
check_not "  ... and their entry is taken from Tor too" "$(formidable "$TOR" -d paypal_subscription_id=I-PASSED -d "item_meta[${frm_field}]=A buyer")" "${MESSAGE}"
check "  ... and one with another subscription isn't" "$(formidable "$TOR" -d paypal_subscription_id=I-OTHER)" "${MESSAGE}"
check "  ... nor a second one, once theirs is stored" "$(formidable "$TOR" -d paypal_subscription_id=I-PASSED -d "item_meta[${frm_field}]=Somebody else")" "${MESSAGE}"
check "  ... storing the clean visitor's and the buyer's" "$(wp db query "SELECT COUNT(*) FROM $(wp db prefix)frm_items" --skip-column-names)" '^2$'
inject subscription-flush "add_action('init', static fn () => remove_action('shutdown', 'wp_ob_end_flush_all', 1));"
paypal "$CLEAN" frm_paypal_create_subscription "form_id=${frm_form}" > /dev/null
check_not "  ... nor does a site that takes WordPress's own flush away" "$(formidable "$TOR" -d paypal_subscription_id=I-PASSED -d "item_meta[${frm_field}]=Another buyer")" "${MESSAGE}"
eject subscription-flush
inject subscription-stuck "add_action('wp_ajax_nopriv_frm_paypal_create_subscription', static fn () => ob_start(null, 0, 0), 4);"
check "a buffer that refuses to end leaves the buyer PayPal's answer, and no request running" "$(paypal "$CLEAN" frm_paypal_create_subscription "form_id=${frm_form}" --max-time 10)" '"subscriptionID":"I-PASSED"'
eject subscription-stuck
check_not "an administrator is no visitor of Formidable's form" "$(formidable "$TOR" -b /tmp/inetd-admin -d "item_meta[${frm_field}]=Staff")" "${MESSAGE}"
check_not "  ... nor of its PayPal button" "$(paypal "$TOR" frm_paypal_create_order "form_id=${frm_form}" -b /tmp/inetd-admin)" "${MESSAGE}"
inject subscription-staff "add_action('wp_ajax_frm_paypal_create_subscription', static fn () => wp_send_json_success(['subscriptionID' => 'I-STAFF']), 5);"
check "  ... whose subscription is made" "$(paypal "$TOR" frm_paypal_create_subscription "form_id=${frm_form}" -b /tmp/inetd-admin)" '"subscriptionID":"I-STAFF"'
check_not "  ... and their entry taken once their login has ended" "$(formidable "$TOR" -d paypal_subscription_id=I-STAFF -d "item_meta[${frm_field}]=Staff signed out")" "${MESSAGE}"
eject subscription-staff
inject subscription-store "add_filter('pre_set_transient_internetdata_subscription_' . md5('formidable/${frm_form}/I-PASSED'), ${fault});"
check "a cache that fails leaves the buyer PayPal's answer" "$(paypal "$CLEAN" frm_paypal_create_subscription "form_id=${frm_form}")" '"subscriptionID":"I-PASSED"\}\}$'
eject subscription-store
eject subscription
wp plugin deactivate formidable > /dev/null
check "the log names each form" "$(wp db query "SELECT DISTINCT detail FROM $(wp db prefix)internetdata_activity WHERE area = 'forms' ORDER BY id DESC LIMIT 4" --skip-column-names | tr '\n' ',')" "Contact"

echo "==> WooCommerce checkout"
wp plugin install woocommerce "${woocommerce[@]}" --activate > /dev/null
wp option update woocommerce_cod_settings '{"enabled":"yes","title":"Cash on delivery"}' --format=json > /dev/null
wp option update woocommerce_coming_soon no > /dev/null
product="$(wp wc product create --name=Widget --regular_price=10 --user=admin --porcelain)"
# A block checkout through the Store API, which keeps the cart by its Cart-Token header, billed to a
# country (DE unless named) in the state that holds postcode 10115 there: WooCommerce 11.3.1 refuses
# a billing state that does not fit its country, and read one sent without a state as CA.
function checkout() {
    local state
    case "${2:-DE}" in
        DE) state=DE-BE ;;
        US) state=NY ;;
    esac
    docker exec "${run}-cli" sh -c "
        headers=\$(curl -sS -D - -o /dev/null -H 'X-Forwarded-For: $1' http://wp/wp-json/wc/store/v1/cart)
        nonce=\$(echo \"\$headers\" | sed -n 's/^[Nn]once: //p' | tr -d '\\r')
        token=\$(echo \"\$headers\" | sed -n 's/^[Cc]art-[Tt]oken: //p' | tr -d '\\r')
        curl -sS -o /dev/null -H \"Nonce: \$nonce\" -H \"Cart-Token: \$token\" -H 'X-Forwarded-For: $1' \\
            -H 'Content-Type: application/json' -d '{\"id\":${product},\"quantity\":1}' http://wp/wp-json/wc/store/v1/cart/add-item
        curl -sS -i -H \"Nonce: \$nonce\" -H \"Cart-Token: \$token\" -H 'X-Forwarded-For: $1' -H 'Content-Type: application/json' \\
            -d '{\"billing_address\":{\"first_name\":\"A\",\"last_name\":\"B\",\"address_1\":\"1 Main St\",\"city\":\"Springfield\",\"postcode\":\"10115\",\"state\":\"${state}\",\"country\":\"${2:-DE}\",\"email\":\"buyer@example.com\"},\"payment_method\":\"cod\"}' \\
            http://wp/wp-json/wc/store/v1/checkout"
}
function order_id() {
    sed -n 's/.*"order_id":\([0-9]*\).*/\1/p' <<< "$1" | head -1
}
settings "{\"signals\":[\"tor\"],\"areas\":$(areas checkout block)}"
out="$(checkout "$TOR")"
check "Refuse the order refuses a Tor buyer's checkout" "$out" "internetdata_blocked"
check "  ... with the message" "$out" "$MESSAGE"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas checkout hold)}"
out="$(checkout "$TOR")"
order="$(order_id "$out")"
held="$order"
check "Hold takes the order" "$out" '"order_id":[0-9]+'
check "  ... and it waits On hold" "$(wp wc shop_order get "${order:-0}" --field=status --user=admin 2>&1)" "^on-hold$"
check "  ... with a note saying why" "$(wp wc order_note list "${order:-0}" --field=note --user=admin 2>&1)" "InternetData flagged this order for Tor\. Placed from ${TOR}"
out="$(checkout "$CLEAN")"
check "a clean buyer's order goes to Processing" "$(wp wc shop_order get "$(order_id "$out")" --field=status --user=admin 2>&1)" "^processing$"
inject address "add_filter('internetdata_client_ip', ${fault});"
settings "{\"signals\":[\"tor\"],\"areas\":$(areas checkout hold),\"fail_closed\":true}"
out="$(checkout "$CLEAN")"
check "an order whose buyer's address can't be read is held as a failed check" \
    "$(wp wc order_note list "$(order_id "$out")" --field=note --user=admin 2>&1)" "Placed from an unknown address\\. Held for review"
eject address
settings "{\"signals\":[],\"areas\":{\"checkout\":{\"action\":\"hold\",\"signals\":[]}},\"checkout_billing\":true}"
out="$(checkout "$CLEAN" US)"
order="$(order_id "$out")"
check "an order billed to another country than its buyer's is held" "$(wp wc shop_order get "${order:-0}" --field=status --user=admin 2>&1)" "^on-hold$"
check "  ... saying which" "$(wp wc order_note list "${order:-0}" --field=note --user=admin 2>&1)" "Billing country differs \(billed to US, connected from DE\)"
out="$(checkout "$CLEAN" DE)"
check "  ... and one billed to the buyer's own goes to Processing" "$(wp wc shop_order get "$(order_id "$out")" --field=status --user=admin 2>&1)" "^processing$"
settings "{\"signals\":[],\"areas\":{\"checkout\":{\"action\":\"block\",\"signals\":[]}},\"checkout_billing\":true}"
check "Refuse the order refuses it at checkout" "$(checkout "$FRENCH" US)" "internetdata_blocked"

echo "==> with a key"
wp option update internetdata_api_key free-key > /dev/null
settings "{\"signals\":[\"vpn\"],\"areas\":$(areas login block)}"
out="$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check_not "a free-plan key cannot block VPNs" "$out" "$MESSAGE"
check "  ... and the settings say so" "$(wp option get internetdata_diagnostics --format=json)" '"gaps":\{"signals":\["vpn"\]'
wp option delete internetdata_diagnostics > /dev/null
wp option update internetdata_api_key max-key > /dev/null
settings "{\"signals\":[\"vpn\"],\"areas\":$(areas login block)}"
out="$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check "a paid key blocks VPNs" "$out" "$MESSAGE"
settings "{\"signals\":[\"hosting\",\"resproxy\"],\"areas\":$(areas checkout block)}"
check "checkout checks carrier proxies by default" "$(checkout 85.255.232.1)" "internetdata_blocked"
check "hosting alone lets a VPN order through" "$(checkout "$VPN")" '"order_id":[0-9]+'
inject checkout-rule "add_filter('internetdata_condition', static fn (\$rule, \$area, \$signals) => \$area === 'checkout' && in_array('hosting', \$signals, true) ? [['isVpn' => true]] : \$rule, 10, 3);"
check "a custom rule sees the signals the shop picked" "$(checkout "$VPN")" "internetdata_blocked"
eject checkout-rule
settings "{\"signals\":[\"resproxy\"],\"areas\":$(areas checkout block),\"checkout_skip_carrier_proxies\":true,\"checkout_billing\":true}"
check "checkout can skip a carrier proxy" "$(checkout 85.255.232.1)" '"order_id":[0-9]+'
check "the billing rule still applies" "$(checkout 85.255.232.1 US)" "internetdata_blocked"
check "checkout still catches other residential proxies" "$(checkout "$RESPROXY")" "internetdata_blocked"
settings "{\"signals\":[\"resproxy\",\"tor\"],\"areas\":$(areas checkout block),\"checkout_skip_carrier_proxies\":true,\"min_hits\":3}"
check "a shared address without a sighting count goes through" "$(checkout 85.255.232.2)" '"order_id":[0-9]+'
check "the site still hears that it cannot count sightings" "$(wp option get internetdata_diagnostics --format=json)" '"gaps":\{"signals":\["resproxy"\]'
settings "{\"signals\":[\"resproxy\"],\"areas\":$(areas login block),\"checkout_skip_carrier_proxies\":true}"
check "the checkout exception leaves sign-in alone" "$(visit 85.255.232.1 http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')" "$MESSAGE"
settings "{\"signals\":[\"resproxy\"],\"areas\":$(areas login block),\"min_hits\":3}"
out="$(visit "$RESPROXY" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check_not "  ... and counts proxy sightings, letting one seen fewer times through" "$out" "$MESSAGE"
wp option update internetdata_api_key quota-spent > /dev/null
settings "{\"signals\":[\"vpn\"],\"areas\":$(areas login block)}"
out="$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check_not "a free-plan key past its quota cannot block VPNs" "$out" "$MESSAGE"
check "  ... and the settings say its quota is used up" "$(wp option get internetdata_diagnostics --format=json)" '"cap":\{"reached":true'
wp option update internetdata_api_key cap-reached > /dev/null
settings "{\"signals\":[\"vpn\"],\"areas\":$(areas login block)}"
out="$(visit "$VPN" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check_not "a paid key past its overage cap cannot block VPNs" "$out" "$MESSAGE"
check "  ... and the settings say the cap is why" "$(wp option get internetdata_diagnostics --format=json)" '"cap":\{"reached":true'
wp option update internetdata_api_key max-key > /dev/null
settings "{\"signals\":[\"resproxy\"],\"areas\":$(areas login block)}"
out="$(visit "$RESPROXY" http://wp/wp-login.php -d 'log=x&pwd=y&wp-submit=Log+In')"
check "a paid key blocks residential proxies" "$out" "$MESSAGE"
check_not "  ... and the cap's note is gone" "$(wp option get internetdata_diagnostics --format=json)" '"cap":'

echo "==> failing open and closed"
wp option update internetdata_api_key spent-key > /dev/null
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"fail_closed\":false}"
check_not "a spent quota lets visitors through" "$(visit "$TOR" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
check "  ... and tells the site owner" "$(wp option get internetdata_diagnostics --format=json)" '"kind":"quota_exceeded"'
settings "{\"signals\":[\"tor\"],\"areas\":$(areas login block),\"fail_closed\":true}"
out="$(visit "$RESPROXY" http://wp/wp-login.php -d 'log=x&pwd=y')"
check "failing closed refuses them" "$out" "check your connection just now"
check_not "  ... without calling their connection a VPN" "$out" "$MESSAGE"
check "  ... and logs it as a failed check" "$(wp db query "SELECT signals FROM wp_internetdata_activity WHERE area = 'login' ORDER BY last_seen DESC, id DESC LIMIT 1" --skip-column-names)" "^unavailable$"
wp option update internetdata_api_key max-key > /dev/null

echo "==> the answer cache"
settings "{\"signals\":[\"resproxy\"],\"areas\":$(areas login block),\"min_hits\":3}"
check_not "a residential proxy seen fewer times than asked passes" "$(visit "$RESPROXY" http://wp/wp-login.php -d 'log=x&pwd=y')" "$MESSAGE"
before="$(lookups "$RESPROXY")"
visit "$RESPROXY" http://wp/wp-login.php -d 'log=x&pwd=y' > /dev/null
check "a second visit from the same address asks the API nothing" "$(lookups "$RESPROXY")" "^${before}$"

echo "==> the activity log"
check "rows count repeats rather than growing" "$(wp db query "SELECT MAX(hits) FROM wp_internetdata_activity" --skip-column-names)" "^[2-9]|^[1-9][0-9]+"

echo "==> the admin screens, in a browser"
if command -v node > /dev/null && node -e "require(process.env.PLAYWRIGHT_MODULE || 'playwright')" > /dev/null 2>&1 ; then
    wp option delete internetdata_api_key > /dev/null
    # The screenshots are the listing's: nothing the scenarios above left behind belongs on them.
    wp option delete internetdata_diagnostics > /dev/null
    settings '{"signals":["country","vpn","tor","hosting"]}'
    address="$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "${run}-wp")"
    mkdir -p dist/screenshots
    if ! node tests/e2e/admin.mjs "$address" "${held:-}" dist/screenshots ; then
        failures=$((failures + 1))
    fi
else
    echo "  skipped: no node with playwright here"
fi

echo "==> PHP's error log"
# A page that died holds no refusal either, so a visitor let through above could be one: this tells them apart.
check "no visit above ended in a fatal error" "$(docker logs "${run}-wp" 2>&1 | grep -o 'PHP Fatal error.\{0,300\}' | sort -u)" "^$"

echo "==> Plugin Check"
wp plugin install plugin-check --activate > /dev/null
report="$(wp plugin check internetdata --format=json 2>&1 || true)"
errors="$({ grep -o '"type":"ERROR"' <<< "$report" || true; } | wc -l)"
warnings="$({ grep -o '"type":"WARNING"' <<< "$report" || true; } | wc -l)"
echo "  Plugin Check: ${errors} errors, ${warnings} warnings"
if [ "$errors" -gt 0 ] ; then
    echo "  FAIL  Plugin Check found errors:" >&2
    sed 's/},{/},\n{/g' <<< "$report" | grep '"type":"ERROR"' | head -40 >&2
    failures=$((failures + 1))
fi
if [ -n "${E2E_REPORT:-}" ] ; then
    printf '%s\n' "$report" > "$E2E_REPORT"
fi

echo "==> uninstall"
wp plugin deactivate internetdata > /dev/null
wp plugin uninstall internetdata --skip-delete > /dev/null
check "the activity table is gone" "$(wp db query "SHOW TABLES LIKE 'wp_internetdata_activity'" --skip-column-names)" "^$"
check "and so are the settings" "$(wp option list --search='internetdata*' --field=option_name)" "^$"

if [ "$failures" -gt 0 ] ; then
    echo "${failures} failed" >&2
    exit 1
fi
echo "all passed"
