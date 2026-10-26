import type { Config } from 'tailwindcss';

export default {
  prefix: 'wpm-pcf-',
  content: ['./assets/src/admin/**/*.{ts,tsx}', './pro/assets/src/**/*.{ts,tsx}'],
  corePlugins: {
    // No global reset inside WP admin.
    preflight: false,
  },
  theme: {
    extend: {
      fontFamily: {
        sans: [
          '"Plus Jakarta Sans"',
          '-apple-system',
          'BlinkMacSystemFont',
          '"Segoe UI"',
          'Roboto',
          '"Helvetica Neue"',
          'Arial',
          'sans-serif',
        ],
      },
      colors: {
        brand: {
          50: 'rgb(var(--wpm-pcf-brand-50) / <alpha-value>)',
          100: 'rgb(var(--wpm-pcf-brand-100) / <alpha-value>)',
          200: 'rgb(var(--wpm-pcf-brand-200) / <alpha-value>)',
          500: 'rgb(var(--wpm-pcf-brand-500) / <alpha-value>)',
          600: 'rgb(var(--wpm-pcf-brand-600) / <alpha-value>)',
          700: 'rgb(var(--wpm-pcf-brand-700) / <alpha-value>)',
        },
        surface: {
          DEFAULT: 'rgb(var(--wpm-pcf-surface) / <alpha-value>)',
          subtle: 'rgb(var(--wpm-pcf-surface-subtle) / <alpha-value>)',
          muted: 'rgb(var(--wpm-pcf-surface-muted) / <alpha-value>)',
        },
        border: {
          DEFAULT: 'rgb(var(--wpm-pcf-border) / <alpha-value>)',
          subtle: 'rgb(var(--wpm-pcf-border-subtle) / <alpha-value>)',
          strong: 'rgb(var(--wpm-pcf-border-strong) / <alpha-value>)',
        },
        text: {
          DEFAULT: 'rgb(var(--wpm-pcf-text) / <alpha-value>)',
          secondary: 'rgb(var(--wpm-pcf-text-secondary) / <alpha-value>)',
          tertiary: 'rgb(var(--wpm-pcf-text-tertiary) / <alpha-value>)',
        },
        success: {
          light: 'rgb(var(--wpm-pcf-success-light) / <alpha-value>)',
          DEFAULT: 'rgb(var(--wpm-pcf-success) / <alpha-value>)',
          dark: 'rgb(var(--wpm-pcf-success-dark) / <alpha-value>)',
        },
        warning: {
          light: 'rgb(var(--wpm-pcf-warning-light) / <alpha-value>)',
          DEFAULT: 'rgb(var(--wpm-pcf-warning) / <alpha-value>)',
          dark: 'rgb(var(--wpm-pcf-warning-dark) / <alpha-value>)',
        },
        error: {
          light: 'rgb(var(--wpm-pcf-error-light) / <alpha-value>)',
          DEFAULT: 'rgb(var(--wpm-pcf-error) / <alpha-value>)',
          dark: 'rgb(var(--wpm-pcf-error-dark) / <alpha-value>)',
        },
      },
      boxShadow: {
        xs: '0 1px 2px 0 rgb(0 0 0 / 0.03)',
        sm: '0 1px 2px 0 rgb(0 0 0 / 0.05)',
        DEFAULT: '0 1px 3px 0 rgb(0 0 0 / 0.08), 0 1px 2px -1px rgb(0 0 0 / 0.08)',
        md: '0 4px 6px -1px rgb(0 0 0 / 0.08), 0 2px 4px -2px rgb(0 0 0 / 0.06)',
        lg: '0 10px 15px -3px rgb(0 0 0 / 0.08), 0 4px 6px -4px rgb(0 0 0 / 0.06)',
        popover: 'var(--wpm-pcf-shadow-popover)',
      },
      borderRadius: {
        sm: '4px',
        DEFAULT: '6px',
        md: '8px',
        lg: '10px',
        xl: '12px',
      },
      keyframes: {
        'fade-in': {
          from: { opacity: '0' },
          to: { opacity: '1' },
        },
      },
      animation: {
        'fade-in': 'fade-in 150ms ease-out',
      },
    },
  },
  plugins: [],
} satisfies Config;
