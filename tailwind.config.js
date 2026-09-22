import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },

            // Marca Dental FS: azul marino y dorado (provisionales hasta tener el logo).
            colors: {
                navy: {
                    DEFAULT: '#0B2447',
                    dark: '#071A35',
                    light: '#12315F',
                },
                gold: {
                    DEFAULT: '#D4AF37',
                    light: '#E6C97C',
                    dark: '#A8871F',
                },
                surface: '#F5F7FB',
                // Modo oscuro (cuidado de la vista): azul desaturado, blanco suave.
                night: {
                    DEFAULT: '#0B1526',
                    card: '#111E34',
                    elevated: '#182A44',
                    text: '#E2E9F3',
                    muted: '#9FB0C8',
                },
            },
        },
    },

    plugins: [forms],
};