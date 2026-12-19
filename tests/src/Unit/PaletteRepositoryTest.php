<?php

declare(strict_types=1);

namespace Drupal\Tests\coloration\Unit;

use Drupal\coloration\Palette\PaletteConstants;
use Drupal\coloration\Palette\PaletteDefinition;
use Drupal\coloration\Palette\PaletteRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PaletteRepository three-layer offline discovery.
 */
#[CoversClass(PaletteRepository::class)]
#[Group('coloration')]
final class PaletteRepositoryTest extends TestCase {

  /**
   * Repository under test.
   */
  private PaletteRepository $repository;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->repository = new PaletteRepository();
  }

  /**
   * Verifies base -> subtheme -> custom 3-layer offline discovery & precedence.
   */
  public function testThreeLayerOfflineDiscovery(): void {
    $basePath = dirname(__DIR__, 3);
    $demoPath = dirname($basePath) . '/coloration_demo';

    $customLight = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#fafafa');
    $customDark = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#151515');
    $customPalette = new PaletteDefinition(
      id: 'site-custom',
      label: 'Site Custom',
      light: $customLight,
      dark: $customDark,
      semantic: PaletteConstants::DEFAULT_SEMANTIC,
      pop: [['label' => 'Brand', 'hex' => '#2255aa']],
    );

    $themePaths = ['coloration' => $basePath];
    if (is_dir($demoPath)) {
      $themePaths['coloration_demo'] = $demoPath;
    }

    $all = $this->repository->discoverAll(
      $themePaths,
      ['site-custom' => $customPalette->toConfigArray()],
    );

    // Layer 1: Base starter palettes discovered.
    $this->assertArrayHasKey('slate', $all);
    $this->assertSame('bundled:coloration', $all['slate']->origin);

    // Layer 2: Subtheme palette discovered when demo theme is present.
    if (is_dir($demoPath)) {
      $this->assertArrayHasKey('paper-studio', $all);
      $this->assertSame('bundled:coloration_demo', $all['paper-studio']->origin);
    }

    // Layer 3: Site custom palette discovered from config.
    $this->assertArrayHasKey('site-custom', $all);
    $this->assertSame('custom', $all['site-custom']->origin);
  }

  /**
   * Verifies active/enabled selection ordering and single-palette lock mode.
   */
  public function testResolveActiveRespectsOrderAndVisitorSwitchFlag(): void {
    $basePath = dirname(__DIR__, 3);
    $all = $this->repository->discoverAll(['coloration' => $basePath]);

    $resolved = $this->repository->resolveActive(
      $all,
      ['redwood', 'slate', 'nonexistent-id'],
      'slate',
      TRUE,
    );

    $this->assertNotNull($resolved['default']);
    $this->assertSame('slate', $resolved['default']->id);
    $this->assertSame(
      ['redwood', 'slate'],
      array_map(static fn(PaletteDefinition $p): string => $p->id, $resolved['enabled']),
    );

    // When visitor palette switching is disabled, emit ONLY default palette.
    $locked = $this->repository->resolveActive(
      $all,
      ['redwood', 'slate'],
      'slate',
      FALSE,
    );
    $this->assertCount(1, $locked['enabled']);
    $this->assertSame('slate', $locked['enabled'][0]->id);
  }

}
