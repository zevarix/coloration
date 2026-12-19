<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Exports PaletteDefinitions as valid Zevarix Themes v2.0.0 JSON packs.
 */
final readonly class PaletteExporter {

  /**
   * Builds a Zevarix Themes v2.0.0 single-palette pack array.
   *
   * @param PaletteDefinition $palette
   *   Validated palette to export.
   *
   * @return array<string, mixed>
   *   Canonical Zevarix Themes pack array.
   */
  public function toSinglePalettePack(PaletteDefinition $palette): array {
    $coloration = [
      'id' => $palette->id,
      'label' => $palette->label,
    ];
    if ($palette->inspiration !== NULL && $palette->inspiration !== '') {
      $coloration['inspiration'] = $palette->inspiration;
    }
    if ($palette->source !== NULL && $palette->source !== '') {
      $coloration['source'] = $palette->source;
    }

    $coloration['light'] = $this->orderedTokens(
      $palette->light,
      $palette->extraLight,
      PaletteConstants::INTERFACE_TOKENS,
    );
    $coloration['dark'] = $this->orderedTokens(
      $palette->dark,
      $palette->extraDark,
      PaletteConstants::INTERFACE_TOKENS,
    );
    $coloration['pop'] = array_values($palette->pop);

    return [
      'version' => $palette->packVersion ?? '1.0.0',
      'name' => $palette->id . '-colorations',
      'description' => sprintf(
        '%s palette exported from Coloration (Zevarix Themes v2.0.0 compatible).',
        $palette->label,
      ),
      'defaultColoration' => $palette->id,
      'defaultTheme' => $palette->defaultTheme,
      'semantic' => [
        'light' => $this->orderedTokens(
          $palette->semantic['light'],
          $palette->extraSemantic['light'],
          PaletteConstants::SEMANTIC_TOKENS,
        ),
        'dark' => $this->orderedTokens(
          $palette->semantic['dark'],
          $palette->extraSemantic['dark'],
          PaletteConstants::SEMANTIC_TOKENS,
        ),
      ],
      'colorations' => [$coloration],
    ];
  }

  /**
   * Serializes a single PaletteDefinition as valid Zevarix Themes JSON.
   *
   * @param PaletteDefinition $palette
   *   Validated palette to export.
   * @param bool $pretty
   *   Whether to format with pretty-print indentation.
   *
   * @return string
   *   UTF-8 JSON string passing PaletteValidator::validatePack().
   *
   * @throws \JsonException
   *   Thrown if JSON encoding fails.
   */
  public function exportSinglePaletteJson(PaletteDefinition $palette, bool $pretty = TRUE): string {
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
    if ($pretty) {
      $flags |= JSON_PRETTY_PRINT;
    }
    return json_encode($this->toSinglePalettePack($palette), $flags) . "\n";
  }

  /**
   * Orders required tokens deterministically followed by sorted extra tokens.
   *
   * @param array<string, string> $required
   *   Required token map.
   * @param array<string, string> $extra
   *   Optional extra token map.
   * @param list<string> $order
   *   Canonical required token order.
   *
   * @return array<string, string>
   *   Deterministically ordered token map.
   */
  private function orderedTokens(array $required, array $extra, array $order): array {
    $result = [];
    foreach ($order as $token) {
      if (isset($required[$token])) {
        $result[$token] = $required[$token];
      }
    }
    ksort($extra);
    foreach ($extra as $token => $hex) {
      $result[$token] = $hex;
    }
    return $result;
  }

}
