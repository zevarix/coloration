<?php

declare(strict_types=1);

namespace Drupal\Tests\coloration\Unit;

use Drupal\coloration\Palette\PaletteConstants;
use Drupal\coloration\Palette\PaletteValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PaletteValidator fail-closed validation rules.
 */
#[CoversClass(PaletteValidator::class)]
#[Group('coloration')]
final class PaletteValidatorTest extends TestCase {

  /**
   * Validator under test.
   */
  private PaletteValidator $validator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->validator = new PaletteValidator();
  }

  /**
   * Builds a valid minimal Zevarix Themes pack array for test mutation.
   *
   * @return array<string, mixed>
   *   Valid Zevarix Themes pack.
   */
  private function createValidPack(): array {
    $light = [];
    $dark = [];
    foreach (PaletteConstants::INTERFACE_TOKENS as $token) {
      $light[$token] = '#fff';
      $dark[$token] = '#101820';
    }
    $light['ink'] = '#111';
    $dark['ink'] = '#f5f5f5';

    return [
      'version' => '1.0.0',
      'name' => 'test-pack',
      'description' => 'Unit test pack.',
      'defaultColoration' => 'test-palette',
      'defaultTheme' => 'light',
      'semantic' => PaletteConstants::DEFAULT_SEMANTIC,
      'colorations' => [
        [
          'id' => 'test-palette',
          'label' => 'Test Palette',
          'inspiration' => 'Crisp test surfaces.',
          'source' => 'Generated for PHPUnit validation.',
          'light' => $light,
          'dark' => $dark,
          'pop' => [
            ['label' => 'Accent one', 'hex' => '#abc'],
            ['label' => 'Accent two', 'hex' => '#123456'],
          ],
        ],
      ],
    ];
  }

  /**
   * Verifies that valid #RGB and #RRGGBB hex values pass validation.
   */
  public function testValidThreeAndSixDigitHexPass(): void {
    $pack = $this->createValidPack();
    $this->assertSame([], $this->validator->validatePack($pack));
    $this->assertTrue($this->validator->isValidHex('#fff'));
    $this->assertTrue($this->validator->isValidHex('#AbC'));
    $this->assertTrue($this->validator->isValidHex('#1a2b3c'));
    $this->assertTrue($this->validator->isValidHex('#1A2B3C'));
  }

  /**
   * Verifies that bundled palettes/starter.themes.json validates cleanly.
   */
  public function testBundledStarterPalettesValidateCleanly(): void {
    $path = dirname(__DIR__, 3) . '/palettes/starter.themes.json';
    $raw = file_get_contents($path);
    $this->assertIsString($raw);

    $parsed = $this->validator->parseRawJson($raw);
    $this->assertSame([], $parsed['errors']);
    $this->assertIsArray($parsed['data']);
    $this->assertSame([], $this->validator->validatePack($parsed['data'], 'starter'));
    $this->assertCount(6, $parsed['data']['colorations']);
  }

  /**
   * Verifies reserved CSS alias and pop token names are rejected.
   */
  public function testRejectsReservedTokenNames(): void {
    $reservedTokens = [
      'accent',
      'accent-hover',
      'accent-soft',
      'pop-0',
      'pop-1',
      'pop-99',
    ];
    foreach ($reservedTokens as $reserved) {
      $pack = $this->createValidPack();
      $pack['colorations'][0]['light'][$reserved] = '#123456';
      $errors = $this->validator->validatePack($pack);
      $this->assertNotEmpty($errors, sprintf('Expected reserved token "%s" to fail.', $reserved));
    }
  }

  /**
   * Verifies interface tokens colliding with semantic tokens are rejected.
   */
  public function testRejectsInterfaceSemanticCollision(): void {
    $pack = $this->createValidPack();
    $pack['colorations'][0]['dark']['red'] = '#ff0000';
    $errors = $this->validator->validatePack($pack);
    $this->assertNotEmpty($errors);
    $this->assertStringContainsString('conflicts with a shared semantic color', $errors[0]['message']);
  }

  /**
   * Verifies CSS selector breakout and property injection payloads fail closed.
   */
  public function testRejectsCssInjectionPayloads(): void {
    // Selector breakout in palette ID.
    $pack = $this->createValidPack();
    $pack['colorations'][0]['id'] = 'x"]{body{display:none}}/*';
    $pack['defaultColoration'] = $pack['colorations'][0]['id'];
    $this->assertNotEmpty($this->validator->validatePack($pack));

    // CSS property injection in hex value.
    $pack2 = $this->createValidPack();
    $pack2['colorations'][0]['light']['ink'] = '#123; background: url(https://evil.example)';
    $this->assertNotEmpty($this->validator->validatePack($pack2));

    // Trailing newline bypass attempt in hex value.
    $pack3 = $this->createValidPack();
    $pack3['colorations'][0]['light']['ink'] = "#123456\n";
    $this->assertNotEmpty($this->validator->validatePack($pack3));

    // Style tag breakout attempt in token name.
    $pack4 = $this->createValidPack();
    $pack4['colorations'][0]['light']['</style><script>alert(1)</script>'] = '#123456';
    $this->assertNotEmpty($this->validator->validatePack($pack4));
  }

  /**
   * Verifies duplicate JSON keys within an object fail closed.
   */
  public function testRejectsDuplicateJsonKeys(): void {
    $json = '{"a":1,"nested":{"ink":"#000","ink":"#fff"}}';
    $parsed = $this->validator->parseRawJson($json);
    $this->assertNull($parsed['data']);
    $this->assertNotEmpty($parsed['errors']);
    $this->assertSame('$.nested.ink', $parsed['errors'][0]['path']);
  }

  /**
   * Verifies payloads larger than 1 MiB fail closed before decoding.
   */
  public function testRejectsOversizedPayload(): void {
    $oversized = str_repeat(' ', PaletteConstants::MAX_IMPORT_BYTES + 1);
    $parsed = $this->validator->parseRawJson($oversized);
    $this->assertNull($parsed['data']);
    $this->assertNotEmpty($parsed['errors']);
    $this->assertStringContainsString('byte limit', $parsed['errors'][0]['message']);
  }

  /**
   * Verifies deeply nested JSON (> 32 levels) fails closed.
   */
  public function testRejectsExcessiveNestingDepth(): void {
    $deep = str_repeat('{"a":', 40) . '1' . str_repeat('}', 40);
    $parsed = $this->validator->parseRawJson($deep);
    $this->assertNull($parsed['data']);
    $this->assertNotEmpty($parsed['errors']);
  }

  /**
   * Verifies missing required tokens fail closed.
   */
  public function testRejectsMissingRequiredTokens(): void {
    $pack = $this->createValidPack();
    unset($pack['colorations'][0]['dark']['detail']);
    $errors = $this->validator->validatePack($pack);
    $this->assertNotEmpty($errors);
    $this->assertSame('colorations[0].dark.detail', $errors[0]['path']);

    $pack2 = $this->createValidPack();
    unset($pack2['semantic']['light']['info-line']);
    $errors2 = $this->validator->validatePack($pack2);
    $this->assertNotEmpty($errors2);
    $this->assertSame('semantic.light.info-line', $errors2[0]['path']);
  }

  /**
   * Verifies malformed hex strings and alpha hex colors are rejected.
   */
  public function testRejectsMalformedHexValues(): void {
    $badHexValues = [
      '#12',
      '#1234',
      '#12345',
      '#12345678',
      'rgb(0,0,0)',
      'white',
      '#ggg',
      ' #fff',
    ];
    foreach ($badHexValues as $badHex) {
      $this->assertFalse($this->validator->isValidHex($badHex), sprintf('Expected "%s" to be rejected.', $badHex));
    }
  }

  /**
   * Verifies DTCG token files and catalog indexes produce actionable errors.
   */
  public function testRejectsDtcgAndCatalogFilesWithClearMessages(): void {
    $dtcg = $this->validator->parseRawJson('{"palettes":{},"status":{}}');
    $this->assertNull($dtcg['data']);
    $this->assertStringContainsString('DTCG', $dtcg['errors'][0]['message']);

    $catalog = $this->validator->parseRawJson('{"collections":[]}');
    $this->assertNull($catalog['data']);
    $this->assertStringContainsString('catalog', $catalog['errors'][0]['message']);
  }

  /**
   * Verifies __proto__ keys are rejected anywhere in JSON.
   */
  public function testRejectsUnsafePrototypeKeys(): void {
    $parsed = $this->validator->parseRawJson('{"__proto__":{"polluted":true}}');
    $this->assertNull($parsed['data']);
    $this->assertNotEmpty($parsed['errors']);
    $this->assertStringContainsString('__proto__', $parsed['errors'][0]['message']);
  }

  /**
   * Verifies C1 controls and Unicode line/paragraph separators are rejected.
   */
  public function testRejectsC1AndUnicodeSeparatorControlChars(): void {
    $badSamples = [
      "Bad\u{0085}Label",
      "Bad\u{2028}Line",
      "Bad\u{2029}Paragraph",
    ];
    foreach ($badSamples as $sample) {
      $pack = $this->createValidPack();
      $pack['colorations'][0]['label'] = $sample;
      $errors = $this->validator->validatePack($pack);
      $this->assertNotEmpty($errors, 'Expected disallowed control char to fail.');
      $this->assertStringContainsString('control characters', $errors[0]['message']);
    }
  }

}
