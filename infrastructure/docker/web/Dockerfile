# syntax=docker/dockerfile:1.7
#
# Next.js public website. Build context: repository root.
#   dev  - `next dev` with source bind-mounted
#   prod - standalone server output, non-root
#
# SITE_ENV is a build argument because it is evaluated at build time (showcase removal,
# robots policy). Production images MUST be built with SITE_ENV=production.

ARG NODE_VERSION=22

FROM node:${NODE_VERSION}-bookworm-slim AS base
ENV PNPM_HOME=/pnpm PATH=/pnpm:$PATH NEXT_TELEMETRY_DISABLED=1
RUN corepack enable
WORKDIR /app

FROM base AS dev
EXPOSE 3000
CMD ["sh", "-c", "pnpm install --frozen-lockfile && pnpm dev --hostname 0.0.0.0"]

FROM base AS build
ARG SITE_ENV=production
ARG SITE_URL=https://whizzonby.com
ARG SITE_INDEXABLE=false
ENV SITE_ENV=$SITE_ENV SITE_URL=$SITE_URL SITE_INDEXABLE=$SITE_INDEXABLE
COPY apps/web/package.json apps/web/pnpm-lock.yaml apps/web/pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile
COPY apps/web/ ./
RUN pnpm build

FROM node:${NODE_VERSION}-bookworm-slim AS prod
ENV NODE_ENV=production NEXT_TELEMETRY_DISABLED=1 PORT=3000 HOSTNAME=0.0.0.0
WORKDIR /app
COPY --from=build --chown=node:node /app/.next/standalone ./
COPY --from=build --chown=node:node /app/.next/static ./.next/static
COPY --from=build --chown=node:node /app/public ./public
USER node
EXPOSE 3000
CMD ["node", "server.js"]
