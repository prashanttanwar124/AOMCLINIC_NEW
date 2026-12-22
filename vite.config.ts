import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';
import type { Plugin } from 'vite';

/**
 * Re-escape Private Use Area icon font glyphs (e.g. PrimeIcons \e925) back to
 * ASCII CSS hex escapes after Vite/LightningCSS minification so icon fonts
 * render reliably even when a web server serves CSS without `charset=utf-8`.
 */
function escapeCssIconGlyphs(): Plugin {
    const decoder = new TextDecoder();

    const escapePua = (css: string): string =>
        css.replace(
            /([\uE000-\uF8FF])([0-9a-fA-F\s])?/g,
            (_match, ch: string, next: string | undefined) => {
                const hex = ch.codePointAt(0)!.toString(16);

                return next !== undefined ? `\\${hex} ${next}` : `\\${hex}`;
            },
        );

    return {
        name: 'escape-css-icon-glyphs',
        enforce: 'post',
        generateBundle(_options, bundle) {
            for (const asset of Object.values(bundle)) {
                if (
                    asset.type !== 'asset' ||
                    !asset.fileName.endsWith('.css')
                ) {
                    continue;
                }

                const sourceText =
                    typeof asset.source === 'string'
                        ? asset.source
                        : decoder.decode(asset.source);

                if (/[\uE000-\uF8FF]/.test(sourceText)) {
                    asset.source = escapePua(sourceText);
                }
            }
        },
    };
}

export default defineConfig({
    build: {
        // Ensure compatibility with Smart TV browsers (Android TV WebView, Fire TV Silk,
        // Samsung Tizen, LG webOS) in addition to modern desktop and mobile browsers.
        target: ['es2020', 'chrome79', 'safari13.1'],
    },
    plugins: [
        laravel({
            input: ['resources/css/app.scss', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Plus Jakarta Sans', {
                    weights: [400, 500, 600, 700, 800],
                }),
            ],
        }),
        inertia(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
        escapeCssIconGlyphs(),
    ],
});
