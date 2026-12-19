<?php

declare(strict_types=1);

namespace Drupal\Tests\coloration\Unit;

use Drupal\coloration\Palette\ContrastAdvisor;
use Drupal\coloration\Palette\PaletteConstants;
use Drupal\coloration\Palette\PaletteDefinition;
use Drupal\coloration\Palette\PaletteImporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ContrastAdvisor WCAG 2.2 luminance and pair analysis.
 */
#[CoversClass(ContrastAdvisor::class)]
#[Group('coloration')]
final class ContrastAdvisorTest extends TestCase {

  /**
   * Contrast advisor under test.
   */
  private ContrastAdvisor $advisor;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->advisor = new ContrastAdvisor();
  }

  /**
   * Verifies canonical WCAG 2.2 contrast ratios including #RGB expansion.
   */
  public function testContrastRatioCalculation(): void {
    $this->assertEqualsWithDelta(21.0, $this->advisor->contrastRatio('#000', '#fff'), 0.001);
    $this->assertEqualsWithDelta(21.0, $this->advisor->contrastRatio('#000000', '#ffffff'), 0.001);
    $this->assertEqualsWithDelta(1.0, $this->advisor->contrastRatio('#336699', '#369'), 0.001);
  }

  /**
   * Verifies all bundled starter palettes pass AA on primary body/card pairs.
   */
  public function testStarterPalettesMeetAaOnPrimaryTextPairs(): void {
    $importer = new PaletteImporter();
    $starterPath = dirname(__DIR__, 3) . '/palettes/starter.themes.json';
    $result = $importer->importFile($starterPath, 'bundled:coloration');
    $this->assertTrue($result->isValid());

    foreach ($result->palettes as $palette) {
      $report = $this->advisor->analyze($palette);
      $this->assertCount(count(ContrastAdvisor::CANONICAL_PAIRS), $report['light']);
      $this->assertCount(count(ContrastAdvisor::CANONICAL_PAIRS), $report['dark']);

      $primaryPairs = ['ink-on-ground', 'ink-on-card', 'ink-on-panel'];
      foreach (['light', 'dark'] as $mode) {
        foreach ($report[$mode] as $entry) {
          if (in_array($entry['id'], $primaryPairs, TRUE)) {
            $this->assertTrue(
              $entry['passes_aa'],
              sprintf(
                'Starter palette %s (%s) failed AA on %s (%s).',
                $palette->id,
                $mode,
                $entry['id'],
                $entry['formatted'],
              ),
            );
          }
        }
      }
    }
  }

  /**
   * Verifies low-contrast pairs produce non-blocking advisories cleanly.
   */
  public function testFlagsLowContrastPairsAsAdvisories(): void {
    $flatLight = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#cccccc');
    $flatDark = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#333333');

    $lowContrast = new PaletteDefinition(
      id: 'low-contrast',
      label: 'Low Contrast',
      light: $flatLight,
      dark: $flatDark,
      semantic: PaletteConstants::DEFAULT_SEMANTIC,
      pop: [['label' => 'Gray', 'hex' => '#888888']],
    );

    $summary = $this->advisor->summarize($lowContrast);
    $this->assertGreaterThan(0, $summary['advisories']);
    $this->assertSame('Fail', $summary['details']['light'][0]['level']);
    $this->assertFalse($summary['details']['light'][0]['passes_aa']);
  }

}
