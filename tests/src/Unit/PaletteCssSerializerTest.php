<?php

declare(strict_types=1);

namespace Drupal\Tests\coloration\Unit;

use Drupal\coloration\Palette\PaletteConstants;
use Drupal\coloration\Palette\PaletteCssSerializer;
use Drupal\coloration\Palette\PaletteDefinition;
use Drupal\coloration\Palette\PaletteImporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PaletteCssSerializer emission, aliases, and resets.
 */
#[CoversClass(PaletteCssSerializer::class)]
#[Group('coloration')]
final class PaletteCssSerializerTest extends TestCase {

  /**
   * Serializer under test.
   */
  private PaletteCssSerializer $serializer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->serializer = new PaletteCssSerializer();
  }

  /**
   * Verifies default palette selectors, aliases, and no-JS system media query.
   */
  public function testSerializesDefaultSelectorsAliasesAndSystemFallback(): void {
    $importer = new PaletteImporter();
    $starterPath = dirname(__DIR__, 3) . '/palettes/starter.themes.json';
    $result = $importer->importFile($starterPath, 'bundled:coloration');
    $this->assertTrue($result->isValid());

    $css = $this->serializer->serialize($result->palettes, 'slate', 'system');

    // Never emit CSS comments in inline <style>.
    $this->assertStringNotContainsString('/*', $css);
    $this->assertStringNotContainsString('*/', $css);
    $this->assertStringNotContainsString('</style', strtolower($css));

    // Exact selectors and aliases.
    $this->assertStringContainsString(
      ':root,:root[data-coloration="slate"],:root[data-coloration="slate"][data-theme="light"]{',
      $css,
    );
    $this->assertStringContainsString('--accent:var(--ink);', $css);
    $this->assertStringContainsString('--accent-hover:var(--ink-hover);', $css);
    $this->assertStringContainsString('--accent-soft:color-mix(in srgb, var(--ink) 9%, var(--card));', $css);

    // No-JS dark fallback emitted for default_mode = 'system'.
    $this->assertStringContainsString(
      '@media (prefers-color-scheme: dark){:root:not([data-theme="light"]),:root[data-coloration="slate"]:not([data-theme="light"]){',
      $css,
    );

    // Non-default palette rules emitted.
    $this->assertStringContainsString(':root[data-coloration="sonoran-dusk"][data-theme="dark"]{', $css);
  }

  /**
   * Verifies prefers-color-scheme fallback is omitted when mode is fixed.
   */
  public function testOmitsSystemMediaQueryForPinnedMode(): void {
    $importer = new PaletteImporter();
    $starterPath = dirname(__DIR__, 3) . '/palettes/starter.themes.json';
    $result = $importer->importFile($starterPath, 'bundled:coloration', ['slate']);

    $cssLight = $this->serializer->serialize($result->palettes, 'slate', 'light');
    $this->assertStringNotContainsString('prefers-color-scheme', $cssLight);

    $cssDark = $this->serializer->serialize($result->palettes, 'slate', 'dark');
    $this->assertStringNotContainsString('prefers-color-scheme', $cssDark);
  }

  /**
   * Verifies initial resets for surplus pop swatches and optional extra tokens.
   */
  public function testEmitsInitialResetsForExtraTokensAndSurplusPops(): void {
    $baseLight = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#f5f5f5');
    $baseDark = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#111111');

    $alpha = new PaletteDefinition(
      id: 'alpha',
      label: 'Alpha',
      light: $baseLight,
      dark: $baseDark,
      semantic: PaletteConstants::DEFAULT_SEMANTIC,
      pop: [
        ['label' => 'P1', 'hex' => '#111111'],
        ['label' => 'P2', 'hex' => '#222222'],
        ['label' => 'P3', 'hex' => '#333333'],
      ],
      extraLight: ['surface-tint' => '#eeeeee'],
      extraDark: ['surface-tint' => '#222222'],
    );

    $beta = new PaletteDefinition(
      id: 'beta',
      label: 'Beta',
      light: $baseLight,
      dark: $baseDark,
      semantic: PaletteConstants::DEFAULT_SEMANTIC,
      pop: [
        ['label' => 'Only one', 'hex' => '#abcdef'],
      ],
    );

    $css = $this->serializer->serialize([$alpha, $beta], 'alpha', 'light');

    $this->assertStringContainsString('--surface-tint:#eeeeee;', $css);
    $this->assertStringContainsString('--surface-tint:initial;', $css);
    $this->assertStringContainsString('--pop-2:initial;--pop-3:initial;', $css);
  }

  /**
   * Verifies fail-closed exception when tampered palette data reaches emitter.
   */
  public function testThrowsOnUnsafePaletteData(): void {
    $baseLight = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#ffffff');
    $baseDark = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#000000');

    $tampered = new PaletteDefinition(
      id: 'bad"]{body{color:red}}',
      label: 'Tampered',
      light: $baseLight,
      dark: $baseDark,
      semantic: PaletteConstants::DEFAULT_SEMANTIC,
      pop: [['label' => 'Pop', 'hex' => '#123']],
    );

    $this->expectException(\InvalidArgumentException::class);
    $this->serializer->serialize([$tampered], $tampered->id, 'light');
  }

}
