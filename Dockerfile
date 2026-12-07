FROM node:22-bookworm-slim

ENV DEBIAN_FRONTEND=noninteractive \
    NODE_ENV=production

RUN apt-get update && apt-get install -y --no-install-recommends \
    nginx \
    php8.2-fpm \
    php8.2-curl \
    php8.2-mbstring \
    git \
    ca-certificates \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Ensure git SSH transitive deps (e.g. libsignal-node) resolve via HTTPS cleanly
RUN git config --global url."https://github.com/".insteadOf "ssh://git@github.com/" \
    && git config --global url."https://github.com/".insteadOf "git+ssh://git@github.com/"

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --omit=dev || npm install --omit=dev

COPY . .

RUN mkdir -p /var/www/empty /run/php /var/log/nginx \
    && sed -i 's/\r$//' /app/docker/entrypoint.sh /app/docker/nginx.conf.template \
    && chmod +x /app/docker/entrypoint.sh \
    && printf "post_max_size = 16M\nupload_max_filesize = 16M\nmemory_limit = 64M\nmax_execution_time = 60\nexpose_php = Off\ndisplay_errors = Off\nlog_errors = On\nerror_log = /dev/stderr\n" > /etc/php/8.2/fpm/conf.d/99-wschecker.ini \
    && printf "[www]\nuser = www-data\ngroup = www-data\nlisten = 127.0.0.1:9000\npm = ondemand\npm.max_children = 6\npm.process_idle_timeout = 10s\npm.max_requests = 300\nclear_env = no\ncatch_workers_output = yes\n" > /etc/php/8.2/fpm/pool.d/www.conf

EXPOSE 10000

CMD ["/app/docker/entrypoint.sh"]
