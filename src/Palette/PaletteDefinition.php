<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Immutable validated representation of a single Zevarix Themes palette.
 */
final readonly class PaletteDefinition {

  /**
   * Constructs a PaletteDefinition value object.
   *
   * @param string $id
   *   Globally unique kebab-case palette ID.
   * @param string $label
   *   Human-readable display name.
   * @param array<string, string> $light
   *   The 20 required light interface tokens (token => hex).
   * @param array<string, string> $dark
   *   The 20 required dark interface tokens (token => hex).
   * @param array{light: array<string, string>, dark: array<string, string>} $semantic
   *   The 12 required semantic tokens per mode.
   * @param list<array{label: string, hex: string}> $pop
   *   Non-empty list of decorative pop swatches.
   * @param string $defaultTheme
   *   Default mode ('light' or 'dark').
   * @param string $origin
   *   Origin descriptor ('bundled:<theme_name>' or 'custom').
   * @param string|null $inspiration
   *   Optional design inspiration note.
   * @param string|null $source
   *   Optional attribution and source note.
   * @param string|null $packName
   *   Originating pack name if imported from a pack.
   * @param string|null $packVersion
   *   Originating pack version if imported from a pack.
   * @param array<string, string> $extraLight
   *   Optional extra light interface tokens.
   * @param array<string, string> $extraDark
   *   Optional extra dark interface tokens.
   * @param array{light: array<string, string>, dark: array<string, string>} $extraSemantic
   *   Optional extra semantic tokens per mode.
   */
  public function __construct(
    public string $id,
    public string $label,
    public array $light,
    public array $dark,
    public array $semantic,
    public array $pop,
    public string $defaultTheme = 'light',
    public string $origin = 'custom',
    public ?string $inspiration = NULL,
    public ?string $source = NULL,
    public ?string $packName = NULL,
    public ?string $packVersion = NULL,
    public array $extraLight = [],
    public array $extraDark = [],
    public array $extraSemantic = ['light' => [], 'dark' => []],
  ) {}

  /**
   * Expands a valid #RGB or #RRGGBB hex string to lowercase #rrggbb.
   *
   * @param string $hex
   *   A valid #RGB or #RRGGBB color string.
   *
   * @return string
   *   The normalized 6-digit lowercase hexadecimal color.
   *
   * @throws \InvalidArgumentException
   *   Thrown when the input is not a valid #RGB or #RRGGBB hex color.
   */
  public static function expandHex(string $hex): string {
    if (preg_match(PaletteConstants::HEX_PATTERN, $hex) !== 1) {
      throw new \InvalidArgumentException(sprintf('Invalid hex color "%s".', $hex));
    }
    $lower = strtolower($hex);
    if (strlen($lower) === 4) {
      return '#' . $lower[1] . $lower[1] . $lower[2] . $lower[2] . $lower[3] . $lower[3];
    }
    return $lower;
  }

  /**
   * Normalizes a valid hex string to lowercase while preserving its length.
   *
   * @param string $hex
   *   A valid #RGB or #RRGGBB color string.
   *
   * @return string
   *   The normalized lowercase hex string.
   *
   * @throws \InvalidArgumentException
   *   Thrown when the input is not a valid #RGB or #RRGGBB hex color.
   */
  public static function normalizeHex(string $hex): string {
    if (preg_match(PaletteConstants::HEX_PATTERN, $hex) !== 1) {
      throw new \InvalidArgumentException(sprintf('Invalid hex color "%s".', $hex));
    }
    return strtolower($hex);
  }

  /**
   * Returns all merged CSS tokens (interface, extras, semantic) for a mode.
   *
   * @param string $mode
   *   Either 'light' or 'dark'.
   *
   * @return array<string, string>
   *   Map of token name to hex color.
   */
  public function tokensForMode(string $mode): array {
    $resolved = $mode === 'dark' ? 'dark' : 'light';
    $interface = $resolved === 'dark' ? $this->dark : $this->light;
    $extraInterface = $resolved === 'dark' ? $this->extraDark : $this->extraLight;
    $semantic = $this->semantic[$resolved];
    $extraSemantic = $this->extraSemantic[$resolved];
    return $interface + $extraInterface + $semantic + $extraSemantic;
  }

  /**
   * Returns all optional extra interface token names defined in either mode.
   *
   * @return list<string>
   *   Unique extra interface token names.
   */
  public function extraInterfaceTokenNames(): array {
    return array_values(array_unique(array_merge(
      array_keys($this->extraLight),
      array_keys($this->extraDark),
    )));
  }

  /**
   * Returns all optional extra semantic token names defined in either mode.
   *
   * @return list<string>
   *   Unique extra semantic token names.
   */
  public function extraSemanticTokenNames(): array {
    return array_values(array_unique(array_merge(
      array_keys($this->extraSemantic['light']),
      array_keys($this->extraSemantic['dark']),
    )));
  }

  /**
   * Returns a clone with a different origin tag.
   *
   * @param string $origin
   *   New origin string (for example 'bundled:coloration' or 'custom').
   *
   * @return self
   *   Updated palette definition.
   */
  public function withOrigin(string $origin): self {
    return new self(
      id: $this->id,
      label: $this->label,
      light: $this->light,
      dark: $this->dark,
      semantic: $this->semantic,
      pop: $this->pop,
      defaultTheme: $this->defaultTheme,
      origin: $origin,
      inspiration: $this->inspiration,
      source: $this->source,
      packName: $this->packName,
      packVersion: $this->packVersion,
      extraLight: $this->extraLight,
      extraDark: $this->extraDark,
      extraSemantic: $this->extraSemantic,
    );
  }

  /**
   * Returns a clone with a different palette ID.
   *
   * @param string $id
   *   New validated kebab-case palette ID.
   *
   * @return self
   *   Updated palette definition.
   */
  public function withId(string $id): self {
    return new self(
      id: $id,
      label: $this->label,
      light: $this->light,
      dark: $this->dark,
      semantic: $this->semantic,
      pop: $this->pop,
      defaultTheme: $this->defaultTheme,
      origin: $this->origin,
      inspiration: $this->inspiration,
      source: $this->source,
      packName: $this->packName,
      packVersion: $this->packVersion,
      extraLight: $this->extraLight,
      extraDark: $this->extraDark,
      extraSemantic: $this->extraSemantic,
    );
  }

  /**
   * Converts the palette into a config-schema-compliant array.
   *
   * @return array<string, mixed>
   *   Array compatible with coloration.palette_definition config schema.
   */
  public function toConfigArray(): array {
    return [
      'label' => $this->label,
      'inspiration' => $this->inspiration,
      'source' => $this->source,
      'pack_name' => $this->packName,
      'pack_version' => $this->packVersion,
      'default_theme' => $this->defaultTheme,
      'light' => $this->light,
      'dark' => $this->dark,
      'extra_light' => $this->extraLight,
      'extra_dark' => $this->extraDark,
      'semantic' => [
        'light' => $this->semantic['light'],
        'dark' => $this->semantic['dark'],
        'extra_light' => $this->extraSemantic['light'],
        'extra_dark' => $this->extraSemantic['dark'],
      ],
      'pop' => array_values($this->pop),
    ];
  }

  /**
   * Hydrates and fail-closed validates a palette from stored configuration.
   *
   * @param string $id
   *   Palette ID key from config.
   * @param array<string, mixed> $data
   *   Raw palette config mapping.
   * @param string $origin
   *   Origin label for the hydrated palette.
   *
   * @return self|null
   *   Validated PaletteDefinition, or NULL if configuration data is invalid.
   */
  public static function fromConfigArray(string $id, array $data, string $origin = 'custom'): ?self {
    $validator = new PaletteValidator();
    if (!$validator->isValidId($id)) {
      return NULL;
    }

    $light = is_array($data['light'] ?? NULL) ? $data['light'] : [];
    $dark = is_array($data['dark'] ?? NULL) ? $data['dark'] : [];
    $extraLight = is_array($data['extra_light'] ?? NULL) ? $data['extra_light'] : [];
    $extraDark = is_array($data['extra_dark'] ?? NULL) ? $data['extra_dark'] : [];
    $semanticRaw = is_array($data['semantic'] ?? NULL) ? $data['semantic'] : [];
    $semanticLight = is_array($semanticRaw['light'] ?? NULL) ? $semanticRaw['light'] : [];
    $semanticDark = is_array($semanticRaw['dark'] ?? NULL) ? $semanticRaw['dark'] : [];
    $extraSemanticLight = is_array($semanticRaw['extra_light'] ?? NULL) ? $semanticRaw['extra_light'] : [];
    $extraSemanticDark = is_array($semanticRaw['extra_dark'] ?? NULL) ? $semanticRaw['extra_dark'] : [];

    $coloration = [
      'id' => $id,
      'label' => $data['label'] ?? NULL,
      'light' => $light + $extraLight,
      'dark' => $dark + $extraDark,
      'pop' => $data['pop'] ?? NULL,
    ];
    if (is_string($data['inspiration'] ?? NULL) && trim($data['inspiration']) !== '') {
      $coloration['inspiration'] = $data['inspiration'];
    }
    if (is_string($data['source'] ?? NULL) && trim($data['source']) !== '') {
      $coloration['source'] = $data['source'];
    }

    $pack = [
      'name' => is_string($data['pack_name'] ?? NULL) && trim($data['pack_name']) !== ''
        ? $data['pack_name']
        : $id . '-colorations',
      'version' => is_string($data['pack_version'] ?? NULL) && trim($data['pack_version']) !== ''
        ? $data['pack_version']
        : '1.0.0',
      'defaultColoration' => $id,
      'defaultTheme' => $data['default_theme'] ?? 'light',
      'semantic' => [
        'light' => $semanticLight + $extraSemanticLight,
        'dark' => $semanticDark + $extraSemanticDark,
      ],
      'colorations' => [$coloration],
    ];

    if ($validator->validatePack($pack, 'config:' . $id) !== []) {
      return NULL;
    }

    $normalizedLight = [];
    $normalizedExtraLight = [];
    foreach ($coloration['light'] as $token => $hex) {
      $tokenKey = (string) $token;
      $cleanHex = self::normalizeHex((string) $hex);
      if (in_array($tokenKey, PaletteConstants::INTERFACE_TOKENS, TRUE)) {
        $normalizedLight[$tokenKey] = $cleanHex;
      }
      else {
        $normalizedExtraLight[$tokenKey] = $cleanHex;
      }
    }

    $normalizedDark = [];
    $normalizedExtraDark = [];
    foreach ($coloration['dark'] as $token => $hex) {
      $tokenKey = (string) $token;
      $cleanHex = self::normalizeHex((string) $hex);
      if (in_array($tokenKey, PaletteConstants::INTERFACE_TOKENS, TRUE)) {
        $normalizedDark[$tokenKey] = $cleanHex;
      }
      else {
        $normalizedExtraDark[$tokenKey] = $cleanHex;
      }
    }

    $normalizedSemantic = ['light' => [], 'dark' => []];
    $normalizedExtraSemantic = ['light' => [], 'dark' => []];
    foreach (PaletteConstants::MODES as $mode) {
      foreach ($pack['semantic'][$mode] as $token => $hex) {
        $tokenKey = (string) $token;
        $cleanHex = self::normalizeHex((string) $hex);
        if (in_array($tokenKey, PaletteConstants::SEMANTIC_TOKENS, TRUE)) {
          $normalizedSemantic[$mode][$tokenKey] = $cleanHex;
        }
        else {
          $normalizedExtraSemantic[$mode][$tokenKey] = $cleanHex;
        }
      }
    }

    $pop = [];
    foreach ($coloration['pop'] as $swatch) {
      $pop[] = [
        'label' => trim((string) $swatch['label']),
        'hex' => self::normalizeHex((string) $swatch['hex']),
      ];
    }

    return new self(
      id: $id,
      label: trim((string) $data['label']),
      light: $normalizedLight,
      dark: $normalizedDark,
      semantic: $normalizedSemantic,
      pop: $pop,
      defaultTheme: (string) ($data['default_theme'] ?? 'light'),
      origin: $origin,
      inspiration: isset($coloration['inspiration']) ? trim((string) $coloration['inspiration']) : NULL,
      source: isset($coloration['source']) ? trim((string) $coloration['source']) : NULL,
      packName: is_string($data['pack_name'] ?? NULL) && trim($data['pack_name']) !== ''
        ? trim($data['pack_name'])
        : NULL,
      packVersion: is_string($data['pack_version'] ?? NULL) && trim($data['pack_version']) !== ''
        ? trim($data['pack_version'])
        : NULL,
      extraLight: $normalizedExtraLight,
      extraDark: $normalizedExtraDark,
      extraSemantic: $normalizedExtraSemantic,
    );
  }

}
