FROM node:22-bookworm-slim AS build

WORKDIR /app

COPY package.json package-lock.json ./
# The tracked lockfile is currently out of sync with package.json. Install only
# inside this disposable build layer and never rewrite the host lockfile.
RUN npm install --no-audit --no-fund --package-lock=false

COPY . .

ARG REACT_APP_API_URL
ENV REACT_APP_API_URL=$REACT_APP_API_URL
ENV GENERATE_SOURCEMAP=false
ENV DISABLE_ESLINT_PLUGIN=true
RUN npm run build

FROM nginx:1.27-alpine

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/build /usr/share/nginx/html

EXPOSE 80
