/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './index.html',
    './src/**/*.{vue,js,ts,jsx,tsx}',
  ],
  theme: {
    extend: {
      fontSize: {
        xs: ['0.8125rem', { lineHeight: '1.25rem' }],   /* 13px */
        sm: ['0.875rem', { lineHeight: '1.375rem' }],   /* 14px */
        base: ['0.9375rem', { lineHeight: '1.5rem' }],  /* 15px */
      },
      fontFamily: {
        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      colors: {
        primary: {
          DEFAULT: '#1677ff',
          50:  '#e8f1ff',
          100: '#d4e8ff',
          200: '#a8d1ff',
          300: '#7bb9ff',
          400: '#4a9dff',
          500: '#1677ff',
          600: '#0f5fcc',
          700: '#0f3d91',
          800: '#0a2d6b',
          900: '#071e45',
        },
        accent: {
          DEFAULT: '#ff2b85',
          50: '#ffe8f2',
          500: '#ff2b85',
          600: '#e61e73',
        },
      },
    },
  },
  plugins: [],
}
