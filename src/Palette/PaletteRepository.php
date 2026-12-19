<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Three-layer offline palette discovery and active selection resolver.
 *
 * Resolution order:
 *  1. Base theme bundled packs (`<base>/palettes/*.themes.json`).
 *  2. Subtheme bundled packs along the inheritance chain.
 *  3. Site-imported custom palettes (`zevarix.custom_palettes` in config).
 */
final readonly class PaletteRepository {

  /**
   * Constructs a PaletteRepository.
   */
  public function __construct(
    private PaletteImporter $importer = new PaletteImporter(),
  ) {}

  /**
   * Discovers bundled palettes across a theme inheritance chain.
   *
   * @param array<string, string> $themePaths
   *   Ordered map of theme machine name => absolute directory path, from root
   *   base theme to active subtheme.
   *
   * @return array<string, PaletteDefinition>
   *   Validated bundled palettes indexed by ID.
   */
  public function discoverBundled(array $themePaths): array {
    $palettes = [];
    foreach ($themePaths as $themeName => $themePath) {
      $paletteDir = rtrim($themePath, '/') . '/palettes';
      if (!is_dir($paletteDir)) {
        continue;
      }

      $files = glob($paletteDir . '/*.themes.json');
      if (!is_array($files) || $files === []) {
        continue;
      }

      // Ensure starter.themes.json loads first, then remaining packs sorted.
      usort($files, static function (string $a, string $b): int {
        $baseA = basename($a);
        $baseB = basename($b);
        if ($baseA === 'starter.themes.json') {
          return -1;
        }
        if ($baseB === 'starter.themes.json') {
          return 1;
        }
        return strcmp($baseA, $baseB);
      });

      foreach ($files as $file) {
        $result = $this->importer->importFile($file, 'bundled:' . $themeName);
        if (!$result->isValid()) {
          continue;
        }
        foreach ($result->palettes as $palette) {
          $palettes[$palette->id] = $palette;
        }
      }
    }

    return $palettes;
  }

  /**
   * Discovers all palettes (bundled layers + site custom palettes).
   *
   * @param array<string, string> $themePaths
   *   Ordered map of theme machine name => absolute directory path.
   * @param array<string, mixed> $customPalettesConfig
   *   Raw `zevarix.custom_palettes` mapping from `<theme>.settings`.
   *
   * @return array<string, PaletteDefinition>
   *   Merged palettes indexed by ID.
   */
  public function discoverAll(array $themePaths, array $customPalettesConfig = []): array {
    $palettes = $this->discoverBundled($themePaths);

    foreach ($customPalettesConfig as $id => $raw) {
      if (!is_array($raw)) {
        continue;
      }
      $definition = PaletteDefinition::fromConfigArray((string) $id, $raw, 'custom');
      if ($definition !== NULL) {
        $palettes[$definition->id] = $definition;
      }
    }

    return $palettes;
  }

  /**
   * Resolves the active default palette and ordered list of enabled palettes.
   *
   * Guarantees that the resolved default palette is always present in the
   * returned enabled list when at least one palette is available.
   *
   * @param array<string, PaletteDefinition> $allPalettes
   *   All discovered palettes keyed by ID.
   * @param list<string> $enabledIds
   *   Configured `enabled_palettes` IDs in desired display order.
   * @param string|null $defaultId
   *   Configured `default_palette` ID.
   * @param bool $allowVisitorSwitch
   *   When FALSE, only the single default palette is emitted to the frontend.
   *
   * @return array{default: ?PaletteDefinition, enabled: list<PaletteDefinition>}
   *   Resolved default palette and active enabled palette list.
   */
  public function resolveActive(
    array $allPalettes,
    array $enabledIds,
    ?string $defaultId,
    bool $allowVisitorSwitch = TRUE,
  ): array {
    if ($allPalettes === []) {
      return ['default' => NULL, 'enabled' => []];
    }

    $enabled = [];
    foreach ($enabledIds as $id) {
      if (is_string($id) && isset($allPalettes[$id]) && !isset($enabled[$id])) {
        $enabled[$id] = $allPalettes[$id];
      }
    }

    if ($enabled === []) {
      $enabled = $allPalettes;
    }

    if (is_string($defaultId) && isset($enabled[$defaultId])) {
      $default = $enabled[$defaultId];
    }
    elseif (is_string($defaultId) && isset($allPalettes[$defaultId])) {
      $default = $allPalettes[$defaultId];
      $enabled = [$default->id => $default] + $enabled;
    }
    else {
      $default = reset($enabled);
    }

    if (!$allowVisitorSwitch) {
      return [
        'default' => $default,
        'enabled' => [$default],
      ];
    }

    return [
      'default' => $default,
      'enabled' => array_values($enabled),
    ];
  }

  /**
   * Normalizes a site/visitor color mode preference string.
   */
  public static function normalizeMode(mixed $mode): string {
    if (is_string($mode) && in_array($mode, PaletteConstants::PREFERENCES, TRUE)) {
      return $mode;
    }
    return 'system';
  }

}
