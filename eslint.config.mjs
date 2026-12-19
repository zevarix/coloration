import js from '@eslint/js';
import prettierConfig from 'eslint-config-prettier';
import yml from 'eslint-plugin-yml';
import globals from 'globals';

export default [
  {
    ignores: [
      'node_modules/**',
      'vendor/**',
      'playwright-report/**',
      'test-results/**',
    ],
  },
  js.configs.recommended,
  {
    files: ['js/**/*.js', 'components/**/*.js'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'script',
      globals: {
        ...globals.browser,
        Drupal: 'readonly',
        drupalSettings: 'readonly',
        once: 'readonly',
      },
    },
    rules: {
      eqeqeq: ['error', 'always'],
      'no-var': 'error',
      'prefer-const': 'error',
      'no-unused-vars': ['error', { argsIgnorePattern: '^_' }],
    },
  },
  {
    files: ['tests/accessibility/**/*.mjs', 'playwright.config.mjs'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'module',
      globals: {
        ...globals.browser,
        ...globals.node,
      },
    },
    rules: {
      eqeqeq: ['error', 'always'],
      'no-var': 'error',
      'prefer-const': 'error',
    },
  },
  ...yml.configs['flat/standard'],
  {
    files: ['**/*.yml', '**/*.yaml'],
    rules: {
      'yml/indent': ['error', 2],
      'yml/no-empty-mapping-value': 'off',
      'yml/plain-scalar': 'off',
      'yml/quotes': ['error', { prefer: 'single', avoidEscape: true }],
    },
  },
  prettierConfig,
];
