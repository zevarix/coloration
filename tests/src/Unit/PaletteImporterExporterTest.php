<?php

declare(strict_types=1);

namespace Drupal\Tests\coloration\Unit;

use Drupal\coloration\Palette\PaletteConstants;
use Drupal\coloration\Palette\PaletteDefinition;
use Drupal\coloration\Palette\PaletteExporter;
use Drupal\coloration\Palette\PaletteImporter;
use Drupal\coloration\Palette\PaletteValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PaletteImporter, PaletteExporter, and config round-trips.
 */
#[CoversClass(PaletteImporter::class)]
#[CoversClass(PaletteExporter::class)]
#[CoversClass(PaletteDefinition::class)]
#[Group('coloration')]
final class PaletteImporterExporterTest extends TestCase {

  /**
   * Importer under test.
   */
  private PaletteImporter $importer;

  /**
   * Exporter under test.
   */
  private PaletteExporter $exporter;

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
    $this->importer = new PaletteImporter($this->validator);
    $this->exporter = new PaletteExporter();
  }

  /**
   * Verifies multi-palette collection import with selective ID filtering.
   */
  public function testImportsSelectedSubsetFromCollectionPack(): void {
    $starterPath = dirname(__DIR__, 3) . '/palettes/starter.themes.json';
    $result = $this->importer->importFile(
      $starterPath,
      'custom',
      ['redwood', 'alpine-lake'],
    );

    $this->assertTrue($result->isValid());
    $this->assertFalse($result->usedDefaultSemantic);
    $this->assertCount(2, $result->palettes);
    $this->assertSame(['alpine-lake', 'redwood'], array_map(
      static fn(PaletteDefinition $p): string => $p->id,
      $result->palettes,
    ));
  }

  /**
   * Verifies bare coloration JSON imports with canonical semantic fallback.
   */
  public function testImportsBareColorationWithDefaultSemanticFallback(): void {
    $light = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#f0f0f0');
    $dark = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#181818');
    $bare = [
      'id' => 'bare-studio',
      'label' => 'Bare Studio',
      'light' => $light,
      'dark' => $dark,
      'pop' => [['label' => 'Ink', 'hex' => '#336699']],
    ];

    $result = $this->importer->importJson(json_encode($bare, JSON_THROW_ON_ERROR));
    $this->assertTrue($result->isValid());
    $this->assertTrue($result->usedDefaultSemantic);
    $this->assertCount(1, $result->palettes);
    $this->assertSame(
      PaletteConstants::DEFAULT_SEMANTIC['light']['red'],
      $result->palettes[0]->semantic['light']['red'],
    );
  }

  /**
   * Verifies single-palette JSON export round-trips cleanly through validator.
   */
  public function testExportRoundTripsThroughValidatorAndImporter(): void {
    $light = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#f9f9f9');
    $dark = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#121212');
    $original = new PaletteDefinition(
      id: 'roundtrip-demo',
      label: 'Roundtrip Demo',
      light: $light,
      dark: $dark,
      semantic: PaletteConstants::DEFAULT_SEMANTIC,
      pop: [
        ['label' => 'Signal', 'hex' => '#3366cc'],
        ['label' => 'Warmth', 'hex' => '#c87032'],
      ],
      defaultTheme: 'light',
      origin: 'custom',
      inspiration: 'Clean studio neutral.',
      source: 'Unit test fixture.',
      packName: 'roundtrip-demo-colorations',
      packVersion: '1.0.0',
      extraLight: ['custom-glow' => '#e8eef8'],
      extraDark: ['custom-glow' => '#1e2838'],
    );

    $json = $this->exporter->exportSinglePaletteJson($original);
    $parsed = $this->validator->parseRawJson($json);
    $this->assertSame([], $parsed['errors']);
    $this->assertSame([], $this->validator->validatePack($parsed['data'], 'export'));

    $reimported = $this->importer->importJson($json);
    $this->assertTrue($reimported->isValid());
    $this->assertCount(1, $reimported->palettes);
    $loaded = $reimported->palettes[0];

    $this->assertSame($original->id, $loaded->id);
    $this->assertSame($original->label, $loaded->label);
    $this->assertSame($original->light, $loaded->light);
    $this->assertSame($original->dark, $loaded->dark);
    $this->assertSame($original->extraLight, $loaded->extraLight);
    $this->assertSame($original->extraDark, $loaded->extraDark);
    $this->assertSame($original->semantic, $loaded->semantic);
    $this->assertSame($original->pop, $loaded->pop);
  }

  /**
   * Verifies config array serialization and fail-closed hydration.
   */
  public function testConfigArrayRoundTripAndFailClosedCorruption(): void {
    $starterPath = dirname(__DIR__, 3) . '/palettes/starter.themes.json';
    $imported = $this->importer->importFile($starterPath, 'custom', ['slate']);
    $palette = $imported->palettes[0];

    $configArray = $palette->toConfigArray();
    $hydrated = PaletteDefinition::fromConfigArray($palette->id, $configArray, 'custom');
    $this->assertNotNull($hydrated);
    $this->assertSame($palette->light, $hydrated->light);
    $this->assertSame($palette->dark, $hydrated->dark);

    // Corrupted hex value in config fails closed with NULL.
    $configArray['light']['ink'] = 'javascript:alert(1)';
    $this->assertNull(PaletteDefinition::fromConfigArray($palette->id, $configArray, 'custom'));
  }

}
