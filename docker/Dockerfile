# syntax=docker/dockerfile:1
#
# omnisense/omnibase with every omnipack/* plugin, as one runnable Symfony
# application: this checkout installed as the bundle, the plugins from
# Packagist (their development branches), a SQLite database, a demo page
# that seeds members, a shop and signs you in - then the shop (/boutiques),
# the forum (/bbs), the mailbox (/messagerie), the forge (/support,
# /compte/licences), the repository viewer (/git) and the back office
# (/admin). Built from the repository root, see docker/compose.yml.
FROM php:8.4-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git openssh-client unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype-dev libxslt1-dev libmagickwand-dev libgit2-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl zip gd bcmath ftp xsl exif \
    && pecl install imagick igbinary \
    && docker-php-ext-enable imagick igbinary

# php-git2 (libgit2 bindings): git/git-bundle, the forge's repository viewer,
# reads every repository in-process through it.
RUN git clone --depth 1 https://github.com/RogerGee/php-git2.git /usr/src/php-git2 \
    && cd /usr/src/php-git2 \
    && phpize \
    && ./configure --with-libgit2=/usr \
    && make -j"$(nproc)" \
    && make install \
    && docker-php-ext-enable git2 \
    && rm -rf /usr/src/php-git2

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

# --- bare Symfony skeleton ---------------------------------------------------
WORKDIR /srv/demo
# --mount: Composer's GitHub token when the build is given one (the CI passes its own with
# --secret id=composer_auth,env=COMPOSER_AUTH), for the API's dist archives; no layer keeps it.
# TEMPORARY HOLD (7.4.2): the skeleton 8.1.*, whose extra.symfony.require (Flex) keeps every symfony/*
# package on 8.1.*, until the family runs on Symfony 8.2 (the harness went red when skeleton 8.2.99 came
# out; DoctrineBundle was 3.4 before and after). Only this application is held: the core's own
# composer.json still allows Symfony 8.2.
RUN --mount=type=secret,id=composer_auth,env=COMPOSER_AUTH composer create-project "symfony/skeleton:8.1.*" . --no-interaction --no-progress

# The glitchr packages are branch releases (N.x-dev); omnibridge/composer, the
# one Composer plugin the core requires, applies the patches and writes the stubs
# the core declares in its composer.json (extra.omnibridge) - doctrine/orm and
# doctrine/dbal are used as published since 4.0.
RUN composer config minimum-stability dev \
    && composer config prefer-stable true \
    && composer config extra.symfony.allow-contrib true \
    && composer config allow-plugins.omnibridge/composer true \
    && composer config allow-plugins.endroid/installer true \
    && composer config allow-plugins.php-http/discovery true

# --- this checkout becomes the installed bundle, the plugins come from Packagist
# (.dockerignore keeps .git, node_modules, var and vendor out of the context)
COPY . /srv/omnibase
ARG PLUGINS="omnipack/admin omnipack/marketplace omnipack/forge omnipack/forum omnipack/mailbox omnipack/docs"
# The bundles the core suggests, all registered by the demo (app/config/bundles.php); scheb/2fa
# and league/flysystem-bundle are required de facto under Symfony (Base\Entity\User implements
# scheb's interfaces, Base\Service\Flysystem extends the bundle's LazyFactory). symfony/monolog-bundle, which
# omnibridge/symfony only suggests since 1.0: the demo registers MonologBundle.
ARG BUNDLES="doctrine/doctrine-bundle symfony/monolog-bundle florianv/swap:^4.0 league/flysystem-ftp scheb/2fa league/flysystem-bundle glitchr/well-known:1.0.*-dev nelmio/security-bundle nelmio/cors-bundle hwi/oauth-bundle symfony/webpack-encore-bundle glitchr/ux-google:1.0.*-dev api-platform/symfony api-platform/doctrine-orm symfony/ux-twig-component web-auth/webauthn-symfony-bundle"
# The Twig extras the core suggests for its templates ({% cache %} in breakpoints.css.twig and the
# widgets, the e-mail frame's inky_to_html and inline_css, format_date()...), required here as a
# Twig site using those templates requires them (lesringostars does): since step F4 of the plan
# "omnibase agnostic" the core no longer brings them, and an image built afresh had none.
ARG TWIG_EXTRAS="twig/cache-extra twig/intl-extra twig/inky-extra twig/cssinliner-extra"
# What the bundles only suggest since their 3.0 and the demo runs with: the forge's repositories, hub and registers,
# the shop's registers, the pages written in Markdown, the classroom's spreadsheets.
ARG SUGGESTED="git/git-bundle:^1.0 omnisense/omnihub:^1.0 omnisense/omnistate:^1.0 omnistate/annuaire-entreprises:^1.0 omnistate/vies:^1.0 league/commonmark:^2.6 phpoffice/phpspreadsheet:^5.0"
# --no-scripts: Flex recipes and cache:clear would compile the container
# against recipe defaults BEFORE the demo config overlay below exists. The
# overlay ships every config file the demo needs; the container is compiled
# at first run instead. (symfony/translation, which the bundle's Translator
# needs, is one of its requirements since 2026-10-09.)
# The shop pays through omnisense/omnitrade (its Stripe provider here) and
# ships through omnisense/omnibus (two carriers here): the sibling families,
# from Packagist, their development branches - the marketplace follows
# omnitrade's 1.x (its catalogue: Model\Product, Stock, Registry::options()).
# The sign-in's family, omnisense/omniauth (identity providers included) and
# its two method packages (webauthn, otp), likewise: the core suggests them, its Base\Auth\ stores and
# their tests (tests/Auth) need them.
# The TimeMachine (timemachine:* commands), glitchr/backup-manager: a suggestion of the core
# since 4.0, required here as a site using it requires it.
# A layer cached from an older build keeps an older 1.x: `docker compose
# build --build-arg OMNI_REFRESH=$(date +%s)` refetches it.
ARG OMNI_REFRESH=0
# --mount: the same token, when given.
RUN --mount=type=secret,id=composer_auth,env=COMPOSER_AUTH echo "omni families as of ${OMNI_REFRESH}" \
    && composer config repositories.omnibase '{"type": "path", "url": "/srv/omnibase", "options": {"symlink": false, "versions": {"omnisense/omnibase": "7.x-dev"}}}' \
    # Since 4.0 the core requires its Foundation alone (Doctrine, Twig, standalone components):
    # a Symfony application adds omnibridge/symfony (the framework) and the bundles its
    # config/bundles.php registers - here every one the core suggests (app/config/bundles.php).
    # omnibridge/eloquent 2.x: Base\Testing\Engines (the parity tests of the core and the plugins) runs both persistences.
    # 7.1: omnibridge/symfony 3.x and omnibridge/doctrine 4.x; the plugins resolve once
    # their constraints allow omnisense/omnibase ^7.0 and omnibridge/symfony ^3.0.
    && composer require "omnisense/omnibase:7.x-dev" "omnibridge/symfony:3.x-dev" "omnibridge/doctrine:4.x-dev" "omnibridge/eloquent:2.x-dev" $(for p in $PLUGINS; do printf '%s:*@dev ' "$p"; done) \
        $BUNDLES $TWIG_EXTRAS $SUGGESTED \
        "omnisense/omnitrade:1.x-dev" "omnitrade/stripe:1.x-dev" "omnisense/omnibus:2.x-dev" "omnibus/offline:2.x-dev" "omnibus/mondial-relay:2.x-dev" \
        "omnisense/omniauth:1.x-dev" "omniauth/webauthn:1.x-dev" "omniauth/otp:1.x-dev" \
        omnipay/stripe symfony/translation symfony/messenger symfony/lock "glitchr/backup-manager:4.0.*-dev" \
        dompdf/dompdf horstoeko/zugferd --no-interaction --no-progress --no-scripts \
    # The guard of the forms (Base\Service\FormGuard): omnisense/omnishield and three of its gateways.
    && composer require "omnisense/omnishield:1.x-dev" "omnishield/akismet:1.x-dev" "omnishield/altcha:1.x-dev" "omnishield/disposable:1.x-dev" --no-interaction --no-progress --no-scripts \
    # Documents signed (Base\Service\Signatures): omnisense/omnisign and its DocuSeal gateway.
    && composer require "omnisense/omnisign:1.x-dev" "omnisign/docuseal:1.x-dev" --no-interaction --no-progress --no-scripts \
    # PHPUnit, for `demo test <plugin>`: a plugin's suite run against this
    # very application (its checkout mounted by compose.checkouts.yml).
    # symfony/browser-kit, the installed Symfony's: from Symfony 8.2 'mailer.message_logger_listener' survives only when 'test.client' or the profiler exists, as on every site.
    && composer require --dev "phpunit/phpunit:^9.6" symfony/browser-kit --no-interaction --no-progress --no-scripts \
    # Recipe leftovers for bundles the demo does not register: the
    # google/recaptcha contrib recipe references a class recaptcha 1.5 no
    # longer ships, and webauthn's expects credential repositories the demo
    # has no use for.
    && rm -f config/packages/google_recaptcha.yaml config/packages/webauthn.yaml config/routes/webauthn_routes.yaml config/routes/api_platform.yaml

# --- demo app overlay: config, entities, one controller, two templates --------
COPY docker/app/ ./
COPY docker/demo.sh /usr/local/bin/demo

# composer's recipe scripts compiled the container BEFORE the overlay was
# copied - drop that stale cache so the first warmup starts clean. The
# bundle's warmers need more than the 128M default.
# The stubs were written by omnibridge/composer at the install, before the
# overlay brought the demo's own App\Entity\User and App\Repository\UserRepository:
# dump-autoload writes them again for the application as it now is (the
# stubs of those two dropped), which `composer omnibridge:stubs --check`
# then finds on disk.
RUN rm -rf var/cache \
    && composer dump-autoload --no-interaction \
    && printf 'memory_limit = 512M\nsession.upload_progress.enabled = 0\n' > /usr/local/etc/php/conf.d/zz-demo.ini \
    && chmod +x /usr/local/bin/demo

EXPOSE 8000
ENTRYPOINT ["demo"]
CMD ["serve"]
