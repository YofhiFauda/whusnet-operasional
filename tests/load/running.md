# BURST SPIKE

docker run --rm -i \
  -p 5665:5665 \
  -v "$(pwd):/work" -w /work \
  -e K6_WEB_DASHBOARD=true \
  -e K6_WEB_DASHBOARD_HOST=0.0.0.0 \
  -e K6_WEB_DASHBOARD_EXPORT=laporan-k6-spike.html \
  -e BASE_URL=https://neighborhood-playlist-exit-encouraged.trycloudflare.com \
  -e PORTAL_CLIENT_SECRET=2cFG8aERjHAfGFFGtXwufKlRXG3OPbJVBjLmUMxxW0pU76liUuM4tEHQqkCRXOIs \
  -e USERS_FILE=user-profile.json \
  -e MODE=spike \
  -e VUS=5000 \
  grafana/k6 run tests/load/portal-burst.k6.js



# RAMP SPIKE

docker run --rm -i \
  -p 5665:5665 \
  -v "$(pwd):/work" -w /work \
  -e K6_WEB_DASHBOARD=true \
  -e K6_WEB_DASHBOARD_HOST=0.0.0.0 \
  -e K6_WEB_DASHBOARD_EXPORT=laporan-k6-ramp.html \
  -e BASE_URL=https://neighborhood-playlist-exit-encouraged.trycloudflare.com \
  -e PORTAL_CLIENT_SECRET=2cFG8aERjHAfGFFGtXwufKlRXG3OPbJVBjLmUMxxW0pU76liUuM4tEHQqkCRXOIs \
  -e USERS_FILE=user-profile.json \
  -e MODE=ramp \
  -e VUS=1000 \
  -e RAMP_MINUTES=5 \
  grafana/k6 run tests/load/portal-burst.k6.js


# BRUTE FORCE
docker run --rm -i \
  -p 5665:5665 \
  -v "$(pwd):/work" -w /work \
  -e K6_WEB_DASHBOARD=true \
  -e K6_WEB_DASHBOARD_HOST=0.0.0.0 \
  -e K6_WEB_DASHBOARD_EXPORT=laporan-k6-brute.html \
  -e BASE_URL=https://neighborhood-playlist-exit-encouraged.trycloudflare.com \
  -e PORTAL_CLIENT_SECRET=2cFG8aERjHAfGFFGtXwufKlRXG3OPbJVBjLmUMxxW0pU76liUuM4tEHQqkCRXOIs \
  -e LOGIN_ID=PNG-I00RQ000609 \
  -e ATTEMPTS=10 \
  grafana/k6 run - < tests/load/portal-bruteforce.k6.js



# SMOKE TEST

docker run --rm -i \
  -p 5665:5665 \
  -v "$(pwd):/work" -w /work \
  -e K6_WEB_DASHBOARD=true \
  -e K6_WEB_DASHBOARD_HOST=0.0.0.0 \
  -e K6_WEB_DASHBOARD_EXPORT=laporan-k6-smoke.html \
  -e BASE_URL=https://neighborhood-playlist-exit-encouraged.trycloudflare.com \
  -e PORTAL_CLIENT_SECRET=2cFG8aERjHAfGFFGtXwufKlRXG3OPbJVBjLmUMxxW0pU76liUuM4tEHQqkCRXOIs \
  -e USERS_FILE=tests/load/user-profile.json \
  -e VUS=20 \
  grafana/k6 run - < tests/load/portal-smoke.k6.js









