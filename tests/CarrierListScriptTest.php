<?php

namespace ProductImport\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Runs the editor's carrier-list parser/renderer (the pure block of source_editor_script.tpl) in Node. */
class CarrierListScriptTest extends TestCase
{
    private static function evaluate(string $call): mixed
    {
        $script = (string) file_get_contents(dirname(__DIR__) . '/views/templates/admin/source_editor_script.tpl');
        $start = strpos($script, '// pi-carrier-list:begin');
        $end = strpos($script, '// pi-carrier-list:end');
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $code = substr($script, $start, $end - $start) . "\nprocess.stdout.write(JSON.stringify($call));";
        $file = tempnam(sys_get_temp_dir(), 'pi-carriers');
        file_put_contents($file, $code);
        $output = shell_exec('node ' . escapeshellarg($file) . ' 2>&1');
        unlink($file);

        return json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
    }

    protected function setUp(): void
    {
        if (trim((string) shell_exec('command -v node')) === '') {
            self::markTestSkipped('node is not installed');
        }
    }

    /** @return array<string, array{0: string, 1: ?array}> */
    public static function expressions(): array
    {
        return [
            'two names' => ["['DPD', 'GLS']", ['DPD', 'GLS']],
            'compact and padded' => ["  [ 'DPD','GLS' ]  ", ['DPD', 'GLS']],
            'empty list' => ['[]', []],
            'blank list' => ['[  ]', []],
            'escaped quote and backslash' => ["['Bob\\'s', 'a\\\\b']", ["Bob's", 'a\\b']],
            'comma inside a name' => ["['A, B']", ['A, B']],
            'duplicates collapse' => ["['DPD', 'DPD']", ['DPD']],
            'unquoted id' => ['[12]', null],
            'feed field' => ["[fields['carrier']]", null],
            'mixed' => ["['DPD', fields['c']]", null],
            'function call' => ["first(['DPD'])", null],
            'plain string' => ["'DPD'", null],
            'trailing comma' => ["['DPD',]", null],
            'unterminated' => ["['DPD]", null],
            'double quotes' => ['["DPD"]', null],
            'bad escape' => ["['a\\nb']", null],
            'concatenation' => ["['A' ~ 'B']", null],
        ];
    }

    #[DataProvider('expressions')]
    public function testParse(string $expression, ?array $names): void
    {
        self::assertSame($names, self::evaluate('carrierListParse(' . json_encode($expression) . ')'));
    }

    public function testRenderRoundTripsThroughParse(): void
    {
        $names = ['DPD', "Bob's \\ post", 'Pošta Slovenije'];
        $rendered = self::evaluate('carrierListRender(' . json_encode($names) . ')');
        self::assertSame("['DPD', 'Bob\\'s \\\\ post', 'Pošta Slovenije']", $rendered);
        self::assertSame($names, self::evaluate('carrierListParse(' . json_encode($rendered) . ')'));
    }
}
