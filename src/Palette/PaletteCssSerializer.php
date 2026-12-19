<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Deterministic, injection-proof CSS custom property serializer.
 *
 * Emits comment-free CSS scoped to [data-coloration="<id>"][data-theme="..."],
 * re-validating every identifier and hex color before emission (fail-closed).
 */
final readonly class PaletteCssSerializer {

  /**
   * Constructs a PaletteCssSerializer.
   */
  public function __construct(
    private PaletteValidator $validator = new PaletteValidator(),
  ) {}

  /**
   * Serializes enabled palettes into strict inline-safe CSS custom properties.
   *
   * @param list<PaletteDefinition> $enabledPalettes
   *   Non-empty ordered list of active palettes.
   * @param string $defaultPaletteId
   *   ID of the default palette (must exist in $enabledPalettes).
   * @param string $defaultMode
   *   Site default preference: 'system', 'light', or 'dark'.
   *
   * @return string
   *   Comment-free CSS string safe for direct inline <style> output.
   *
   * @throws \InvalidArgumentException
   *   Thrown if any palette ID, token name, or hex value fails re-validation.
   */
  public function serialize(
    array $enabledPalettes,
    string $defaultPaletteId,
    string $defaultMode = 'system',
  ): string {
    if ($enabledPalettes === []) {
      return '';
    }

    $indexed = [];
    $extraInterfaceKeys = [];
    $extraSemanticKeys = [];
    $maxPop = 0;

    foreach ($enabledPalettes as $palette) {
      $this->assertSafePalette($palette);
      $indexed[$palette->id] = $palette;
      foreach ($palette->extraInterfaceTokenNames() as $extraKey) {
        $extraInterfaceKeys[$extraKey] = TRUE;
      }
      foreach ($palette->extraSemanticTokenNames() as $extraKey) {
        $extraSemanticKeys[$extraKey] = TRUE;
      }
      $maxPop = max($maxPop, count($palette->pop));
    }

    $defaultPalette = $indexed[$defaultPaletteId] ?? reset($indexed);
    $extraInterface = array_keys($extraInterfaceKeys);
    sort($extraInterface);
    $extraSemantic = array_keys($extraSemanticKeys);
    sort($extraSemantic);

    $rules = [];

    // 1. Default palette light block (also sets :root baseline & aliases).
    $defaultLightDecls = array_merge(
      ['color-scheme:light'],
      $this->modeDeclarations($defaultPalette, 'light', $extraInterface, $extraSemantic, $maxPop),
      [
        '--accent:var(--ink)',
        '--accent-hover:var(--ink-hover)',
        '--accent-soft:color-mix(in srgb, var(--ink) 9%, var(--card))',
      ],
    );
    $rules[] = $this->formatRule(
      sprintf(
        ':root,:root[data-coloration="%s"],:root[data-coloration="%s"][data-theme="light"]',
        $defaultPalette->id,
        $defaultPalette->id,
      ),
      $defaultLightDecls,
    );

    // 2. Default palette dark block.
    $defaultDarkDecls = array_merge(
      ['color-scheme:dark'],
      $this->modeDeclarations($defaultPalette, 'dark', $extraInterface, $extraSemantic, $maxPop),
    );
    $rules[] = $this->formatRule(
      sprintf(
        ':root[data-theme="dark"],:root[data-coloration="%s"][data-theme="dark"]',
        $defaultPalette->id,
      ),
      $defaultDarkDecls,
    );

    // 3. No-JS prefers-color-scheme fallback when site default is 'system'.
    if ($defaultMode === 'system') {
      $mediaRule = $this->formatRule(
        sprintf(
          ':root:not([data-theme="light"]),:root[data-coloration="%s"]:not([data-theme="light"])',
          $defaultPalette->id,
        ),
        $defaultDarkDecls,
      );
      $rules[] = '@media (prefers-color-scheme: dark){' . $mediaRule . '}';
    }

    // 4. Additional enabled palettes (each emits both light and dark modes).
    foreach ($indexed as $palette) {
      if ($palette->id === $defaultPalette->id) {
        continue;
      }

      $lightDecls = array_merge(
        ['color-scheme:light'],
        $this->modeDeclarations($palette, 'light', $extraInterface, $extraSemantic, $maxPop),
      );
      $rules[] = $this->formatRule(
        sprintf(
          ':root[data-coloration="%s"],:root[data-coloration="%s"][data-theme="light"]',
          $palette->id,
          $palette->id,
        ),
        $lightDecls,
      );

      $darkDecls = array_merge(
        ['color-scheme:dark'],
        $this->modeDeclarations($palette, 'dark', $extraInterface, $extraSemantic, $maxPop),
      );
      $rules[] = $this->formatRule(
        sprintf(':root[data-coloration="%s"][data-theme="dark"]', $palette->id),
        $darkDecls,
      );
    }

    return implode("\n", $rules);
  }

  /**
   * Builds CSS declarations for one palette and mode, including initial resets.
   *
   * @param PaletteDefinition $palette
   *   Validated palette.
   * @param string $mode
   *   Mode name ('light' or 'dark').
   * @param list<string> $extraInterface
   *   Union of optional extra interface token names across enabled palettes.
   * @param list<string> $extraSemantic
   *   Union of optional extra semantic token names across enabled palettes.
   * @param int $maxPop
   *   Maximum pop swatch count across all enabled palettes.
   *
   * @return list<string>
   *   CSS declaration strings without trailing semicolons.
   */
  private function modeDeclarations(
    PaletteDefinition $palette,
    string $mode,
    array $extraInterface,
    array $extraSemantic,
    int $maxPop,
  ): array {
    $decls = [];
    $interfaceMap = $mode === 'dark' ? $palette->dark : $palette->light;
    $extraInterfaceMap = $mode === 'dark' ? $palette->extraDark : $palette->extraLight;
    $semanticMap = $palette->semantic[$mode];
    $extraSemanticMap = $palette->extraSemantic[$mode] ?? [];

    foreach (PaletteConstants::INTERFACE_TOKENS as $token) {
      $decls[] = sprintf('--%s:%s', $token, $interfaceMap[$token]);
    }
    foreach ($extraInterface as $token) {
      $value = $extraInterfaceMap[$token] ?? 'initial';
      $decls[] = sprintf('--%s:%s', $token, $value);
    }
    foreach (PaletteConstants::SEMANTIC_TOKENS as $token) {
      $decls[] = sprintf('--%s:%s', $token, $semanticMap[$token]);
    }
    foreach ($extraSemantic as $token) {
      $value = $extraSemanticMap[$token] ?? 'initial';
      $decls[] = sprintf('--%s:%s', $token, $value);
    }
    for ($index = 0; $index < $maxPop; $index++) {
      $value = $palette->pop[$index]['hex'] ?? 'initial';
      $decls[] = sprintf('--pop-%d:%s', $index + 1, $value);
    }

    return $decls;
  }

  /**
   * Formats a single CSS rule block without comments.
   *
   * @param string $selector
   *   Safe CSS selector.
   * @param list<string> $declarations
   *   Safe CSS declarations.
   */
  private function formatRule(string $selector, array $declarations): string {
    return $selector . '{' . implode(';', $declarations) . ';}';
  }

  /**
   * Re-validates all identifiers and hex values before CSS emission.
   *
   * @throws \InvalidArgumentException
   *   Thrown if any value violates the strict CSS emission contract.
   */
  private function assertSafePalette(PaletteDefinition $palette): void {
    if (!$this->validator->isValidId($palette->id)) {
      throw new \InvalidArgumentException(sprintf('Unsafe palette ID "%s".', $palette->id));
    }

    foreach (PaletteConstants::MODES as $mode) {
      $interface = $mode === 'dark' ? $palette->dark : $palette->light;
      foreach (PaletteConstants::INTERFACE_TOKENS as $required) {
        if (!isset($interface[$required]) || !$this->validator->isValidHex($interface[$required])) {
          throw new \InvalidArgumentException(sprintf(
            'Missing or invalid %s.%s token in palette "%s".',
            $mode,
            $required,
            $palette->id,
          ));
        }
      }

      $semantic = $palette->semantic[$mode] ?? [];
      foreach (PaletteConstants::SEMANTIC_TOKENS as $required) {
        if (!isset($semantic[$required]) || !$this->validator->isValidHex($semantic[$required])) {
          throw new \InvalidArgumentException(sprintf(
            'Missing or invalid semantic.%s.%s token in palette "%s".',
            $mode,
            $required,
            $palette->id,
          ));
        }
      }

      $extras = ($mode === 'dark' ? $palette->extraDark : $palette->extraLight)
        + ($palette->extraSemantic[$mode] ?? []);
      foreach ($extras as $token => $hex) {
        if (!$this->validator->isValidTokenName((string) $token) || !$this->validator->isValidHex((string) $hex)) {
          throw new \InvalidArgumentException(sprintf(
            'Unsafe extra token "%s" in palette "%s".',
            (string) $token,
            $palette->id,
          ));
        }
      }
    }

    if ($palette->pop === []) {
      throw new \InvalidArgumentException(sprintf('Palette "%s" must have at least one pop swatch.', $palette->id));
    }
    foreach ($palette->pop as $index => $swatch) {
      if (!isset($swatch['hex']) || !$this->validator->isValidHex((string) $swatch['hex'])) {
        throw new \InvalidArgumentException(sprintf(
          'Unsafe pop swatch hex at index %d in palette "%s".',
          $index,
          $palette->id,
        ));
      }
    }
  }

}
