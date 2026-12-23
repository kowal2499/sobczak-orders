const Encore = require('@symfony/webpack-encore');
const path = require('path');

// Manually configure the runtime environment if not already configured yet by the "encore" command.
// It's useful when you use tools that rely on webpack.config.js file.
if (!Encore.isRuntimeEnvironmentConfigured()) {
    Encore.configureRuntimeEnvironment(process.env.NODE_ENV || 'dev');
}

Encore
    // directory where compiled assets will be stored
    .setOutputPath('../public/build/')
    // public path used by the web server to access the output path
    .setPublicPath('/build')
    .addEntry('app', './js/app.js')
    .addEntry('app-vue', './js-vue/app-vue.js')
    .addEntry('app-login', './js-login/app-login.js')

    // When enabled, Webpack "splits" your files into smaller pieces for greater optimization.
    .splitEntryChunks()

    // will require an extra script tag for runtime.js
    // but, you probably want this, unless you're building a single-page app
    .enableSingleRuntimeChunk()

    /*
     * FEATURE CONFIG
     *
     * Enable & configure other features below. For a full
     * list of features, see:
     * https://symfony.com/doc/current/frontend.html#adding-more-features
     */
    .cleanupOutputBeforeBuild(['**/*', '!.gitignore'])
    .enableBuildNotifications()
    .enableSourceMaps(!Encore.isProduction())
    // Also in dev: lazy-loaded chunks keep their names across builds, so without a content hash the
    // browser mixes cached and fresh chunks ("Cannot find module") after a rebuild.
    .enableVersioning()
    // Bootstrap 4 is frozen on @import and the old Sass functions; quietDeps mutes it, and @import is
    // silenced because our own sheets can only move to @use together with a Bootstrap upgrade.
    // The legacy JS API stays: sass-loader 13 resolves `~` and webpack aliases only through it.
    .enableSassLoader((options) => {
        options.sassOptions = {
            quietDeps: true,
            silenceDeprecations: ['import', 'legacy-js-api'],
        };
    })
    .enableVueLoader()
    .addAliases({
        '@': path.resolve(__dirname, 'js-vue/src'),
        'css': path.resolve(__dirname, 'css')}
    )
;

module.exports = Encore.getWebpackConfig();
