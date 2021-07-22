module.exports = {
	env: {
		browser: true,
		es2021: true,
	},
	extends: ['google', 'prettier'],
	parser: '@typescript-eslint/parser',
	parserOptions: {
		ecmaVersion: 12,
		sourceType: 'module',
	},
	plugins: ['@typescript-eslint'],
	rules: {
		indent: ['error', 'tab'],
		'require-jsdoc': ['off'],
		'no-tabs': 0,
	},
};
