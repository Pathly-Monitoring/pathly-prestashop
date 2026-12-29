<?php

namespace PrestaShop\Module\Pathly\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Every phrase of the module is translated in the six languages (fr, en, es, de, it, pt-BR),
 * like `php tools/translations.php --check` does in the CI.
 */
class TranslationsTest extends TestCase
{
    /**
     * @return string[]
     */
    private function phrases()
    {
        $root = __DIR__ . '/../..';
        $phrases = [];
        preg_match_all("/->l\\('((?:[^'\\\\]|\\\\.)*)'\\)/", (string) file_get_contents($root . '/pathly.php'), $matches);
        foreach ($matches[1] as $raw) {
            $phrases[] = stripslashes($raw);
        }
        foreach (glob($root . '/views/templates/*/*.tpl') as $template) {
            preg_match_all("/\\{l s='((?:[^'\\\\]|\\\\.)*)' mod='pathly'\\}/", (string) file_get_contents($template), $matches);
            foreach ($matches[1] as $raw) {
                $phrases[] = stripslashes($raw);
            }
        }

        return array_values(array_unique($phrases));
    }

    public function testTheModuleHasPhrases()
    {
        $this->assertGreaterThan(90, count($this->phrases()));
    }

    /**
     * @dataProvider languages
     */
    public function testNoPhraseIsMissing($language)
    {
        $dictionary = json_decode((string) file_get_contents(__DIR__ . '/../../tools/i18n/' . $language . '.json'), true);
        $this->assertIsArray($dictionary);
        $missing = [];
        foreach ($this->phrases() as $phrase) {
            if (!isset($dictionary[$phrase]) || $dictionary[$phrase] === '') {
                $missing[] = $phrase;
            }
        }
        $this->assertSame([], $missing, 'Phrases without translation in ' . $language);
    }

    public function languages()
    {
        return [['fr'], ['es'], ['de'], ['it'], ['pt']];
    }

    public function testEveryTranslationFileIsBuilt()
    {
        foreach (['fr', 'es', 'de', 'it', 'pt', 'br'] as $file) {
            $path = __DIR__ . '/../../translations/' . $file . '.php';
            $this->assertFileExists($path);
            $this->assertStringContainsString('prestashop>pathly_', (string) file_get_contents($path));
        }
        $this->assertSame(
            file_get_contents(__DIR__ . '/../../translations/pt.php'),
            file_get_contents(__DIR__ . '/../../translations/br.php')
        );
    }
}
