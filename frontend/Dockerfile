FROM httpd:2.4-alpine

# Proxy /api -> backend e cabeçalhos de cache (ver docker/app.conf).
COPY docker/app.conf /usr/local/apache2/conf/extra/app.conf
RUN echo 'Include conf/extra/app.conf' >> /usr/local/apache2/conf/httpd.conf

COPY public/ /usr/local/apache2/htdocs/
