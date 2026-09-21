module.exports = {
  content: [
    './*.php',
    './inc/**/*.php',
    './template-parts/**/*.php',
    './assets/js/**/*.js',
  ],
  safelist: [
    'line-clamp-2',
    'line-clamp-3',
    'prose',
    { pattern: /^(bg|text|border)-(white|black|neutral|indigo|fuchsia|amber|teal|emerald|stone|orange|cyan|red)-(50|100|200|300|400|500|600|700|800|900)$/ },
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Geist', '-apple-system', 'BlinkMacSystemFont', '"Segoe UI"', 'sans-serif'],
        serif: ['Fraunces', 'Georgia', 'serif'],
        mono: ['"Geist Mono"', 'ui-monospace', 'monospace'],
        geist: ['Geist', 'sans-serif'],
      },
    },
  },
  plugins: [],
};
