import base from './tailwind.config.js';

// Keep every shared, customer, auth, builder-runtime and Blade source. Only
// these three admin-only roots are excluded from the storefront utility build.
export default {
    ...base,
    content: [
        ...base.content,
        '!./resources/js/Pages/Admin/**/*.{js,jsx,ts,tsx}',
        '!./resources/js/Components/Admin/**/*.{js,jsx,ts,tsx}',
        '!./resources/js/Layouts/Admin/**/*.{js,jsx,ts,tsx}',
    ],
};
