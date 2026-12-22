import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import react from 'eslint-plugin-react';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import typescript from 'typescript-eslint';

/** @type {import('eslint').Linter.Config[]} */
export default [
    js.configs.recommended,
    ...typescript.configs.recommended,
    {
        ...react.configs.flat.recommended,
        ...react.configs.flat['jsx-runtime'], // Required for React 17+
        languageOptions: {
            globals: {
                ...globals.browser,
            },
        },
        rules: {
            'react/react-in-jsx-scope': 'off',
            'react/prop-types': 'off',
            'react/no-unescaped-entities': 'off',
        },
        settings: {
            react: {
                version: 'detect',
            },
        },
    },
    {
        plugins: {
            'react-hooks': reactHooks,
        },
        rules: {
            'react-hooks/rules-of-hooks': 'error',
            'react-hooks/exhaustive-deps': 'warn',
        },
    },
    {
        // まちがいやすい書き方を止めるルール（くわしくは docs/development-flow.md）
        rules: {
            // 空の catch や if を禁止する（エラーの握りつぶしを防ぐ）
            'no-empty': ['error', { allowEmptyCatch: false }],
            // 変えない変数は const にする（うっかり上書きを防ぐ）
            'prefer-const': 'error',
            // 受け取った引数を書きかえない（呼んだ側の値まで変わるのを防ぐ）
            'no-param-reassign': ['error', { props: true }],
            // Link の prefetch（マウスを乗せただけで、裏で画面を読みこむ）を禁止する。
            // 使っている途中で止められた人が、裏の読みこみでログアウトされ、1回しか出ない理由の文を見られなくなるため
            'no-restricted-syntax': [
                'error',
                {
                    selector: "JSXOpeningElement[name.name='Link'] > JSXAttribute[name.name='prefetch']",
                    message: 'Link に prefetch はつけない（止められた人に、ログアウトの理由が出なくなるため）。',
                },
            ],
        },
    },
    {
        ignores: ['vendor', 'node_modules', 'public', 'bootstrap/ssr', 'tailwind.config.js'],
    },
    prettier, // Turn off all rules that might conflict with Prettier
];
