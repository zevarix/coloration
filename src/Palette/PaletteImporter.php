<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Imports and normalizes Zevarix Themes v2.0.0 JSON into PaletteDefinitions.
 */
final readonly class PaletteImporter {

  /**
   * Constructs a PaletteImporter.
   */
  public function __construct(
    private PaletteValidator $validator = new PaletteValidator(),
  ) {}

  /**
   * Parses raw JSON (pack, Workbench export, or bare coloration) fail-closed.
   *
   * @param string $rawJson
   *   Raw JSON text.
   * @param string $origin
   *   Origin descriptor ('custom' or 'bundled:<theme>').
   * @param list<string>|null $selectedIds
   *   Optional allowlist of palette IDs to keep from a multi-palette pack.
   *
   * @return PaletteImportResult
   *   Immutable import result with either validated palettes or errors.
   */
  public function importJson(
    string $rawJson,
    string $origin = 'custom',
    ?array $selectedIds = NULL,
  ): PaletteImportResult {
    $parsed = $this->validator->parseRawJson($rawJson);
    if ($parsed['errors'] !== [] || $parsed['data'] === NULL) {
      return new PaletteImportResult(errors: $parsed['errors']);
    }

    $data = $parsed['data'];

    // Full Zevarix Themes pack or Workbench single-palette export.
    if (array_key_exists('colorations', $data)) {
      $errors = $this->validator->validatePack($data, 'import');
      if ($errors !== []) {
        return new PaletteImportResult(errors: $errors);
      }

      [$semantic, $extraSemantic] = $this->splitSemanticMaps($data['semantic']);
      $packName = trim((string) $data['name']);
      $packVersion = trim((string) $data['version']);
      $defaultTheme = (string) $data['defaultTheme'];
      $defaultColoration = (string) $data['defaultColoration'];

      $selectedLookup = $selectedIds !== NULL ? array_fill_keys($selectedIds, TRUE) : NULL;
      $palettes = [];
      foreach ($data['colorations'] as $entry) {
        $id = (string) $entry['id'];
        if ($selectedLookup !== NULL && !isset($selectedLookup[$id])) {
          continue;
        }
        $palettes[] = $this->buildDefinition(
          $entry,
          $semantic,
          $extraSemantic,
          $defaultTheme,
          $origin,
          $packName,
          $packVersion,
        );
      }

      if ($palettes === []) {
        return new PaletteImportResult(errors: [
          [
            'path' => 'colorations',
            'message' => 'No matching palettes were selected for import.',
          ],
        ]);
      }

      return new PaletteImportResult(
        palettes: $palettes,
        errors: [],
        usedDefaultSemantic: FALSE,
        packName: $packName,
        packVersion: $packVersion,
        defaultColoration: $defaultColoration,
        defaultTheme: $defaultTheme,
      );
    }

    // Bare single coloration object convenience fallback.
    if (
      isset($data['id'], $data['light'], $data['dark'], $data['pop'])
      && !array_key_exists('semantic', $data)
    ) {
      $errors = $this->validator->validateColoration($data, PaletteConstants::SEMANTIC_TOKENS);
      if ($errors !== []) {
        return new PaletteImportResult(errors: $errors);
      }

      $id = (string) $data['id'];
      if ($selectedIds !== NULL && !in_array($id, $selectedIds, TRUE)) {
        return new PaletteImportResult(errors: [
          [
            'path' => 'id',
            'message' => 'Selected palette ID does not match the imported coloration.',
          ],
        ]);
      }

      $palette = $this->buildDefinition(
        $data,
        PaletteConstants::DEFAULT_SEMANTIC,
        ['light' => [], 'dark' => []],
        'light',
        $origin,
        NULL,
        NULL,
      );

      return new PaletteImportResult(
        palettes: [$palette],
        errors: [],
        usedDefaultSemantic: TRUE,
        packName: NULL,
        packVersion: NULL,
        defaultColoration: $palette->id,
        defaultTheme: 'light',
      );
    }

    // Fallback: validate as pack so missing pack fields produce clear errors.
    $errors = $this->validator->validatePack($data, 'import');
    $fallbackErrors = [
      [
        'path' => '$',
        'message' => 'JSON must be a Zevarix Themes pack or single coloration object.',
      ],
    ];
    return new PaletteImportResult(errors: $errors !== [] ? $errors : $fallbackErrors);
  }

  /**
   * Reads and imports a local JSON file with fail-closed size verification.
   *
   * @param string $filePath
   *   Absolute path to a local .json file.
   * @param string $origin
   *   Origin descriptor.
   * @param list<string>|null $selectedIds
   *   Optional palette ID filter.
   */
  public function importFile(
    string $filePath,
    string $origin = 'custom',
    ?array $selectedIds = NULL,
  ): PaletteImportResult {
    if (!is_file($filePath) || !is_readable($filePath)) {
      return new PaletteImportResult(errors: [
        [
          'path' => '$',
          'message' => sprintf('Palette file "%s" could not be read.', basename($filePath)),
        ],
      ]);
    }

    $size = filesize($filePath);
    if ($size === FALSE || $size > PaletteConstants::MAX_IMPORT_BYTES) {
      return new PaletteImportResult(errors: [
        [
          'path' => '$',
          'message' => sprintf(
            'Palette file exceeds the %d byte limit.',
            PaletteConstants::MAX_IMPORT_BYTES,
          ),
        ],
      ]);
    }

    $rawJson = file_get_contents($filePath);
    if ($rawJson === FALSE) {
      return new PaletteImportResult(errors: [
        [
          'path' => '$',
          'message' => sprintf('Failed to read palette file "%s".', basename($filePath)),
        ],
      ]);
    }

    return $this->importJson($rawJson, $origin, $selectedIds);
  }

  /**
   * Splits required and optional extra semantic tokens per mode.
   *
   * @param array<string, array<string, string>> $semanticRaw
   *   Validated semantic map with 'light' and 'dark' keys.
   *
   * @return array<int, array<string, array<string, string>>>
   *   Tuple of [requiredSemantic, extraSemantic].
   */
  private function splitSemanticMaps(array $semanticRaw): array {
    $required = ['light' => [], 'dark' => []];
    $extra = ['light' => [], 'dark' => []];

    foreach (PaletteConstants::MODES as $mode) {
      foreach ($semanticRaw[$mode] as $token => $hex) {
        $tokenName = (string) $token;
        $normalizedHex = PaletteDefinition::normalizeHex((string) $hex);
        if (in_array($tokenName, PaletteConstants::SEMANTIC_TOKENS, TRUE)) {
          $required[$mode][$tokenName] = $normalizedHex;
        }
        else {
          $extra[$mode][$tokenName] = $normalizedHex;
        }
      }
    }

    return [$required, $extra];
  }

  /**
   * Builds an immutable PaletteDefinition from a validated coloration array.
   *
   * @param array<string, mixed> $entry
   *   Validated coloration entry.
   * @param array{light: array<string, string>, dark: array<string, string>} $semantic
   *   Normalized required semantic tokens.
   * @param array{light: array<string, string>, dark: array<string, string>} $extraSemantic
   *   Normalized optional extra semantic tokens.
   * @param string $defaultTheme
   *   Default mode ('light' or 'dark').
   * @param string $origin
   *   Origin string.
   * @param string|null $packName
   *   Originating pack name.
   * @param string|null $packVersion
   *   Originating pack version.
   */
  private function buildDefinition(
    array $entry,
    array $semantic,
    array $extraSemantic,
    string $defaultTheme,
    string $origin,
    ?string $packName,
    ?string $packVersion,
  ): PaletteDefinition {
    $light = [];
    $extraLight = [];
    foreach ($entry['light'] as $token => $hex) {
      $tokenName = (string) $token;
      $normalizedHex = PaletteDefinition::normalizeHex((string) $hex);
      if (in_array($tokenName, PaletteConstants::INTERFACE_TOKENS, TRUE)) {
        $light[$tokenName] = $normalizedHex;
      }
      else {
        $extraLight[$tokenName] = $normalizedHex;
      }
    }

    $dark = [];
    $extraDark = [];
    foreach ($entry['dark'] as $token => $hex) {
      $tokenName = (string) $token;
      $normalizedHex = PaletteDefinition::normalizeHex((string) $hex);
      if (in_array($tokenName, PaletteConstants::INTERFACE_TOKENS, TRUE)) {
        $dark[$tokenName] = $normalizedHex;
      }
      else {
        $extraDark[$tokenName] = $normalizedHex;
      }
    }

    $pop = [];
    foreach ($entry['pop'] as $swatch) {
      $pop[] = [
        'label' => trim((string) $swatch['label']),
        'hex' => PaletteDefinition::normalizeHex((string) $swatch['hex']),
      ];
    }

    $inspiration = isset($entry['inspiration']) && is_string($entry['inspiration'])
      ? trim($entry['inspiration'])
      : NULL;
    $source = isset($entry['source']) && is_string($entry['source'])
      ? trim($entry['source'])
      : NULL;

    return new PaletteDefinition(
      id: (string) $entry['id'],
      label: trim((string) $entry['label']),
      light: $light,
      dark: $dark,
      semantic: $semantic,
      pop: $pop,
      defaultTheme: $defaultTheme,
      origin: $origin,
      inspiration: $inspiration !== '' ? $inspiration : NULL,
      source: $source !== '' ? $source : NULL,
      packName: $packName,
      packVersion: $packVersion,
      extraLight: $extraLight,
      extraDark: $extraDark,
      extraSemantic: $extraSemantic,
    );
  }

}
