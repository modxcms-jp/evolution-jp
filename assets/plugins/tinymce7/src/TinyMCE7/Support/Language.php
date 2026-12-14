<?php
declare(strict_types=1);

namespace TinyMCE7\Support;

final class Language
{
    private array $lexicon = [];
    private bool $lexiconLoaded = false;

    /**
     * 管理画面の言語（manager_language。ja・en・pt-BR のような言語のコード）から TinyMCE の言語を決める。
     * TinyMCE の言語ファイルは地域つきを pt_BR のように書くので、- を _ にする
     */
    public function detectUiLanguage(): string
    {
        $modx = evo();
        $managerLanguage = is_object($modx) ? $modx->config('manager_language', '') : '';
        if (!is_object($modx) || !$modx->isLanguageCode($managerLanguage)) {
            return 'en';
        }

        return str_replace('-', '_', $managerLanguage);
    }

    public function languageUrl(string $language): string
    {
        $language = trim($language);
        if ($language === '') {
            $language = 'en';
        }

        $languageFile = $language . '.js';
        $localPaths = [
            'assets/plugins/tinymce7/tinymce/js/tinymce/langs/' . $languageFile,
            'assets/plugins/tinymce7/langs/' . strtolower($language) . '.js',
        ];

        foreach ($localPaths as $relativePath) {
            $fullPath = MODX_BASE_PATH . $relativePath;
            if (is_file($fullPath)) {
                return MODX_BASE_URL . $relativePath;
            }
        }

        // No CDN fallback: Tiny Cloud 公式の言語パックはローカル配置前提のため、
        // 言語ファイルが見つからない場合は language_url を指定しない（TinyMCE 既定 = 英語）。
        return '';
    }

    public function lexicon(): array
    {
        if ($this->lexiconLoaded) {
            return $this->lexicon;
        }

        $this->lexicon = [];
        $languageKeys = ['en'];

        $managerLanguage = '';
        $modx = evo();
        if (is_object($modx)) {
            $managerLanguage = (string)$modx->config('manager_language', '');
        }

        $managerLanguage = trim($managerLanguage);
        if ($managerLanguage !== '' && $managerLanguage !== 'en') {
            $dashPosition = strpos($managerLanguage, '-');
            if ($dashPosition !== false) {
                $base = substr($managerLanguage, 0, $dashPosition);
                if ($base !== '' && $base !== 'en') {
                    $languageKeys[] = $base;
                }
            }

            $languageKeys[] = $managerLanguage;
        }

        $languageKeys = array_values(array_unique($languageKeys));

        foreach ($languageKeys as $langKey) {
            $this->lexicon = array_merge($this->lexicon, $this->loadLexiconFor($langKey));
        }

        $this->lexiconLoaded = true;

        return $this->lexicon;
    }

    public function translate(string $key, string $default): string
    {
        $lexicon = $this->lexicon();

        if (isset($lexicon[$key]) && is_string($lexicon[$key]) && $lexicon[$key] !== '') {
            return $lexicon[$key];
        }

        return $default;
    }

    private function loadLexiconFor(string $language): array
    {
        $lexicon = [];
        $language = trim($language);

        if ($language === '') {
            return $lexicon;
        }

        $languageVariants = $this->languageVariants($language);

        $paths = [];
        $srcLangDir = dirname(__DIR__) . '/lang';
        foreach ($languageVariants as $variant) {
            $paths[] = $srcLangDir . "/{$variant}.php";
            $paths[] = MODX_BASE_PATH . "manager/includes/lang/{$variant}/tinymce7.php";
            $paths[] = MODX_BASE_PATH . "assets/plugins/tinymce7/langs/mgr/{$variant}.php";
        }

        foreach ($paths as $path) {
            if (!is_file($path)) {
                continue;
            }

            $_lang = [];
            include $path;

            if (isset($_lang) && is_array($_lang)) {
                $lexicon = array_merge($lexicon, $_lang);
            }
            unset($_lang);
        }

        return $lexicon;
    }

    /**
     * @return list<string>
     */
    private function languageVariants(string $language): array
    {
        $variants = [];

        $addVariant = static function (string $candidate) use (&$variants): void {
            if ($candidate === '') {
                return;
            }

            if (!in_array($candidate, $variants, true)) {
                $variants[] = $candidate;
            }
        };

        $addVariant($language);

        if (strpos($language, '-') !== false) {
            $addVariant(str_replace('-', '_', $language));
        }

        $lowercase = strtolower($language);
        if ($lowercase !== $language) {
            $addVariant($lowercase);

            if (strpos($lowercase, '-') !== false) {
                $addVariant(str_replace('-', '_', $lowercase));
            }
        }

        return $variants;
    }
}
