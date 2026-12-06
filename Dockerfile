FROM python:3-bookworm

# DOWNLOADS_DIR and LEGO_LOG_FILE are the fallback names, so compose files that set them keep
# working; STUDSTASH_DATA_DIR and STUDSTASH_LOG_FILE win when set.
ENV DEBIAN_FRONTEND=noninteractive \
    TZ=Etc/UTC \
    LEGO_LOG_FILE=/var/log/lego.log \
    DOWNLOADS_DIR=/downloads

RUN apt-get update && apt-get -y install tzdata && apt-get -y clean

RUN apt-get -y update && apt-get -y upgrade && apt-get -y clean
RUN apt-get -y install \
        curl \
        lighttpd \
        php-cgi \
        php-cli \
        php-curl \
        php-mbstring \
        && apt-get -y clean

RUN cp /etc/lighttpd/conf-available/05-auth.conf /etc/lighttpd/conf-enabled/
RUN cp /etc/lighttpd/conf-available/15-fastcgi-php.conf /etc/lighttpd/conf-enabled/
RUN cp /etc/lighttpd/conf-available/10-fastcgi.conf /etc/lighttpd/conf-enabled/
# Debian's php config passes only PATH, SHELL and USER to php-cgi; without that list php-cgi gets
# the whole environment, so the STUDSTASH_* settings and their fallbacks reach the app
RUN sed -i '/"bin-copy-environment"/,/),/d' /etc/lighttpd/conf-enabled/15-fastcgi-php.conf \
 && ! grep -q bin-copy-environment /etc/lighttpd/conf-enabled/15-fastcgi-php.conf
RUN echo 'dir-listing.activate = "enable"' >> /etc/lighttpd/lighttpd.conf
# the configuration and the lock files in the data folder are not for the browser
RUN printf '%s\n' '$HTTP["url"] =~ "^/downloads/(config\.json|locks/)" {' '  url.access-deny = ( "" )' '}' >> /etc/lighttpd/lighttpd.conf
RUN mkdir -p /var/run/lighttpd
RUN touch /var/run/lighttpd/php-fastcgi.socket
RUN chown -R www-data /var/run/lighttpd

# public/ is the document root; src/ and bin/ sit next to it, as in the repository
COPY public/ /var/www/html/
COPY src/ /var/www/src/
COPY bin/ /var/www/bin/
RUN chown -R www-data /var/www/

RUN ln -s /downloads /var/www/html/downloads

EXPOSE 80

COPY start.sh /
RUN chmod u+x start.sh

HEALTHCHECK --interval=30s --timeout=5s CMD curl -fsS http://localhost/api.php?action=health >/dev/null || exit 1

CMD ["bash", "-c", "/start.sh"]
