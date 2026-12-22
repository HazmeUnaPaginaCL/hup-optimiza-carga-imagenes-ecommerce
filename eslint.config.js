/**
 * Configuración de ESLint para HUP - Optimiza y Carga Imágenes Ecommerce
 *
 * Objetivo principal: detectar referencias a funciones o variables que no existen
 * (regla no-undef), que `node --check` no ve porque solo valida sintaxis.
 *
 * Uso:
 *   npm run lint      → revisa
 *   npm run lint:fix  → corrige lo que se pueda automáticamente
 */

module.exports = [
    {
        files: [ 'assets/js/**/*.js', 'docs/examples/**/*.js' ],

        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'script', // scripts encolados, no módulos ES

            globals: {
                // Navegador
                window: 'readonly',
                document: 'readonly',
                console: 'readonly',
                setTimeout: 'readonly',
                clearTimeout: 'readonly',
                setInterval: 'readonly',
                clearInterval: 'readonly',
                confirm: 'readonly',
                alert: 'readonly',
                sessionStorage: 'readonly',
                localStorage: 'readonly',
                FormData: 'readonly',
                URLSearchParams: 'readonly',

                // WordPress / WooCommerce
                jQuery: 'readonly',
                wp: 'readonly',
                ajaxurl: 'readonly',

                // La configuración del panel llega como window.hupciConfig
                // (wp_add_inline_script), así que no hace falta declararla.
            },
        },

        rules: {
            // La razón de ser de esta configuración
            'no-undef': 'error',

            // Errores reales que es fácil introducir editando a mano.
            // caughtErrors 'none': los catch(e) que no usan el error son idiomáticos aquí.
            'no-unused-vars': [ 'warn', { args: 'none', caughtErrors: 'none' } ],
            'no-dupe-keys': 'error',
            'no-dupe-args': 'error',
            'no-duplicate-case': 'error',
            'no-unreachable': 'error',
            'no-cond-assign': 'error',
            'no-constant-condition': 'error',
            'no-empty': [ 'error', { allowEmptyCatch: true } ],
            'no-fallthrough': 'error',
            'no-func-assign': 'error',
            'no-irregular-whitespace': 'error',
            'no-sparse-arrays': 'error',
            'use-isnan': 'error',
            'valid-typeof': 'error',

            // No debe quedar depuración en producción
            'no-console': 'warn',
            'no-debugger': 'error',
            // confirm() antes de una acción destructiva es un patrón normal del
            // admin de WordPress, no un descuido
            'no-alert': 'off',

            // Buenas prácticas mínimas, sin imponer estilo
            eqeqeq: [ 'warn', 'smart' ],
            'no-eval': 'error',
            'no-implied-eval': 'error',
        },
    },
];
