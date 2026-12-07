#!/bin/bash
# From the repository root, use a disposable container with no external network.
# docker run --rm --network none -v "$PWD/public:/source:ro" -v "$PWD/tools:/qa:ro" httpd:2.4 bash /qa/check-crawler-rules.sh
set -eu
test -f /.dockerenv && test -f /source/.htaccess || exit 2
cd /usr/local/apache2
cp /source/.htaccess htdocs/.htaccess
printf 'mock front controller\n' >htdocs/index.php
cp /source/robots.txt htdocs/robots.txt
sed -i 's/^#LoadModule headers_module/LoadModule headers_module/' conf/httpd.conf
sed -i -e 's/^#LoadModule rewrite_module/LoadModule rewrite_module/' -e 's/^#LoadModule remoteip_module/LoadModule remoteip_module/' conf/httpd.conf
cat >>conf/httpd.conf <<'CFG'
ServerName rezultati.net
RemoteIPHeader X-Test-Remote
RemoteIPInternalProxy 127.0.0.1
<Directory "/usr/local/apache2/htdocs">
    AllowOverride All
    DirectoryIndex disabled
    DirectoryIndex index.php
</Directory>
CFG
httpd -v |head -1
httpd -t
httpd -k start
sleep 1
bad=0; n=0
testreq() {
 local name=$1 expect=$2 ua=$3 ip=${4:-192.0.2.1} ref=${5:-} path=${6:-/utakmica/test} host=${7:-rezultati.net} method=${8:-GET}
 exec 7<>/dev/tcp/127.0.0.1/80
 printf '%s %s HTTP/1.1\r\nHost: %s\r\nUser-Agent: %s\r\nX-Test-Remote: %s\r\n' "$method" "$path" "$host" "$ua" "$ip" >&7
 if [[ -n "$ref" ]]; then printf 'Referer: %s\r\n' "$ref" >&7; fi
 printf 'Connection: close\r\n\r\n' >&7
 read -r proto code text <&7
 local response
 response=$(cat <&7)
 if [[ "$expect" == 403 ]] && ! grep -iq '^Cache-Control: .*no-store' <<<"$response"; then
   echo "TEST $name missing no-store"; ((bad+=1))
 fi
 exec 7>&-
 ((n+=1))
 echo "TEST $name $code expected $expect"
 if [[ "$code" != "$expect" ]];then ((bad+=1));fi
}
mac='Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36'
iphone='Mozilla/5.0 (iPhone; CPU iPhone OS 13_2_3 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.0.3 Mobile/15E148 Safari/604.1'
google='Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
testreq google 200 "$google" 145.223.147.10
testreq bing 200 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'
testreq mobile 200 "$iphone"
testreq macOtherNetwork 200 "$mac"
testreq macWithRef 200 "$mac" 145.223.147.10 https://rezultati.net/
testreq www 301 "$google" 192.0.2.1 '' /utakmica/test www.rezultati.net
testreq legacy 200 "$google" 192.0.2.1 '' /soccer/test
testreq robots 200 "$google" 192.0.2.1 '' /robots.txt
testreq sitemap 200 "$google" 192.0.2.1 '' /sitemap.xml
if [[ ${1:-} != baseline ]];then
 testreq baidu 403 'Mozilla/5.0 (compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)'
 testreq render 403 'Mozilla/5.0 (compatible; Baiduspider-render/2.0; +http://www.baidu.com/search/spider.html)'
 testreq bytes 403 'Mozilla/5.0 (Linux; Android 5.0) AppleWebKit/537.36 (KHTML, like Gecko) Mobile Safari/537.36 (compatible; Bytespider; https://zhanzhang.toutiao.com/)'
 testreq petal 403 'Mozilla/5.0 (Linux; Android 7.0;) AppleWebKit/537.36 (HTML, like Gecko) Mobile Safari/537.36 (compatible; PetalBot;+https://webmaster.petalsearch.com/)'
 testreq macExpected 403 "$mac" 145.223.147.10
 testreq macHead 403 "${mac/136/131}" 207.166.161.10 '' /tim/test rezultati.net HEAD
 testreq mac133 403 "${mac/136/133}" 145.223.131.10
 testreq macOtherVersion 200 "${mac/136/137}" 145.223.147.10
 testreq macOutside 200 "$mac" 145.223.143.10
 testreq macPost 200 "$mac" 145.223.147.10 '' /test rezultati.net POST
 testreq iphoneExpected 403 "$iphone" 43.165.65.10
 testreq iphoneRef 200 "$iphone" 43.165.65.10 https://rezultati.net/
 testreq iphoneOtherVersion 200 "${iphone/13_2_3/17_2_3}" 43.165.65.10
 testreq iphoneOutside 200 "$iphone" 43.163.65.10
 testreq iphonePost 200 "$iphone" 43.165.65.10 '' /test rezultati.net POST
 testreq googleTencent 200 "$google" 43.165.65.10
 testreq notNamed 200 'NotBaiduspider'
 testreq caseInsensitive 403 'bYTeSpIDEr'
 testreq legacyBot 403 'PetalBot' 192.0.2.1 '' /soccer/example
 for bot in Baiduspider Baiduspider-render Bytespider PetalBot; do
   testreq "robots-$bot" 200 "$bot" 192.0.2.1 '' /robots.txt
 done
fi
echo "TOTAL $n FAILED $bad"
exit "$bad"
