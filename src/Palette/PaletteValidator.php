<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Strict, fail-closed validator for Zevarix Themes v2.0.0 JSON palettes.
 */
final class PaletteValidator {

  /**
   * Checks whether a string is a valid kebab-case palette ID.
   */
  public function isValidId(string $id): bool {
    return $id !== ''
      && strlen($id) <= PaletteConstants::MAX_ID_LENGTH
      && preg_match(PaletteConstants::ID_PATTERN, $id) === 1;
  }

  /**
   * Checks whether a string is a valid, non-reserved token name.
   */
  public function isValidTokenName(string $token): bool {
    return $token !== ''
      && strlen($token) <= PaletteConstants::MAX_TOKEN_LENGTH
      && preg_match(PaletteConstants::TOKEN_PATTERN, $token) === 1
      && !$this->isReservedToken($token);
  }

  /**
   * Checks whether a token name is reserved for generated aliases or pops.
   */
  public function isReservedToken(string $token): bool {
    return in_array($token, PaletteConstants::RESERVED_TOKENS, TRUE)
      || preg_match(PaletteConstants::POP_RESERVED_PATTERN, $token) === 1;
  }

  /**
   * Checks whether a string is a plain #RGB or #RRGGBB hex color.
   */
  public function isValidHex(string $hex): bool {
    return preg_match(PaletteConstants::HEX_PATTERN, $hex) === 1;
  }

  /**
   * Validates raw JSON limits, syntax, depth, node count, and duplicate keys.
   *
   * @param string $rawJson
   *   Raw untrusted JSON text.
   *
   * @return array{data: ?array<string, mixed>, errors: list<array{path: string, message: string}>}
   *   Decoded associative root object or a non-empty list of errors.
   */
  public function parseRawJson(string $rawJson): array {
    if (strlen($rawJson) > PaletteConstants::MAX_IMPORT_BYTES) {
      return [
        'data' => NULL,
        'errors' => [
          [
            'path' => '$',
            'message' => sprintf(
              'JSON payload exceeds the %d byte limit.',
              PaletteConstants::MAX_IMPORT_BYTES,
            ),
          ],
        ],
      ];
    }

    if (str_contains($rawJson, "\0")) {
      return [
        'data' => NULL,
        'errors' => [
          [
            'path' => '$',
            'message' => 'JSON payload must not contain NUL bytes.',
          ],
        ],
      ];
    }

    if (trim($rawJson) === '') {
      return [
        'data' => NULL,
        'errors' => [
          [
            'path' => '$',
            'message' => 'JSON payload must not be empty.',
          ],
        ],
      ];
    }

    try {
      $decoded = json_decode(
        $rawJson,
        TRUE,
        PaletteConstants::MAX_JSON_DEPTH,
        JSON_THROW_ON_ERROR,
      );
    }
    catch (\JsonException $e) {
      return [
        'data' => NULL,
        'errors' => [
          [
            'path' => '$',
            'message' => 'Invalid JSON: ' . $e->getMessage(),
          ],
        ],
      ];
    }

    if (!is_array($decoded) || array_is_list($decoded)) {
      return [
        'data' => NULL,
        'errors' => [
          [
            'path' => '$',
            'message' => 'Root JSON value must be an object.',
          ],
        ],
      ];
    }

    $nodeCount = 0;
    if (!$this->countNodes($decoded, $nodeCount)) {
      return [
        'data' => NULL,
        'errors' => [
          [
            'path' => '$',
            'message' => sprintf(
              'JSON payload exceeds the %d node complexity limit.',
              PaletteConstants::MAX_JSON_NODES,
            ),
          ],
        ],
      ];
    }

    $duplicates = $this->findDuplicateKeyPaths($rawJson);
    if ($duplicates !== []) {
      $errors = [];
      foreach ($duplicates as $duplicatePath) {
        $errors[] = [
          'path' => $duplicatePath,
          'message' => sprintf('Duplicate JSON object key at %s.', $duplicatePath),
        ];
      }
      return ['data' => NULL, 'errors' => $errors];
    }

    $protoErrors = [];
    $this->rejectUnsafeKeys($decoded, '$', $protoErrors);
    if ($protoErrors !== []) {
      return ['data' => NULL, 'errors' => $protoErrors];
    }

    $unsupportedError = $this->detectUnsupportedFormat($decoded);
    if ($unsupportedError !== NULL) {
      return ['data' => NULL, 'errors' => [$unsupportedError]];
    }

    return ['data' => $decoded, 'errors' => []];
  }

  /**
   * Validates a decoded Zevarix Themes pack (single-palette or collection).
   *
   * @param array<string, mixed> $pack
   *   Decoded pack object.
   * @param string $source
   *   Human-readable label for error reporting.
   *
   * @return list<array{path: string, message: string}>
   *   List of validation errors (empty when valid).
   */
  public function validatePack(array $pack, string $source = 'pack'): array {
    $errors = [];
    if (array_is_list($pack)) {
      $errors[] = ['path' => '$', 'message' => $source . ' must be an object.'];
      return $errors;
    }

    $this->validateRequiredText(
      $pack['name'] ?? NULL,
      'name',
      $source . '.name',
      PaletteConstants::MAX_LABEL_LENGTH,
      $errors,
    );
    $this->validateRequiredText(
      $pack['version'] ?? NULL,
      'version',
      $source . '.version',
      64,
      $errors,
    );
    if (array_key_exists('description', $pack)) {
      $this->validateOptionalText(
        $pack['description'],
        'description',
        $source . '.description',
        PaletteConstants::MAX_NOTE_LENGTH,
        $errors,
      );
    }

    $semanticTokenNames = [];
    if (!$this->isRecord($pack['semantic'] ?? NULL)) {
      $errors[] = [
        'path' => 'semantic',
        'message' => $source . '.semantic must be an object.',
      ];
    }
    else {
      foreach (PaletteConstants::MODES as $mode) {
        $modeMap = $pack['semantic'][$mode] ?? NULL;
        $this->validateColorMap(
          $modeMap,
          PaletteConstants::SEMANTIC_TOKENS,
          'semantic.' . $mode,
          $source . '.semantic.' . $mode,
          $errors,
        );
        if ($this->isRecord($modeMap)) {
          foreach (array_keys($modeMap) as $tokenName) {
            $semanticTokenNames[(string) $tokenName] = TRUE;
          }
        }
      }
    }

    $ids = [];
    if (
      !isset($pack['colorations'])
      || !is_array($pack['colorations'])
      || !array_is_list($pack['colorations'])
      || $pack['colorations'] === []
    ) {
      $errors[] = [
        'path' => 'colorations',
        'message' => $source . '.colorations must be a nonempty array.',
      ];
    }
    elseif (count($pack['colorations']) > PaletteConstants::MAX_PALETTES_PER_PACK) {
      $errors[] = [
        'path' => 'colorations',
        'message' => sprintf(
          '%s.colorations exceeds the maximum of %d palettes.',
          $source,
          PaletteConstants::MAX_PALETTES_PER_PACK,
        ),
      ];
    }
    else {
      $semanticNames = array_keys($semanticTokenNames);
      foreach ($pack['colorations'] as $index => $coloration) {
        $entryPath = 'colorations[' . $index . ']';
        if (!$this->isRecord($coloration)) {
          $errors[] = [
            'path' => $entryPath,
            'message' => $source . '.' . $entryPath . ' entry must be an object.',
          ];
          continue;
        }
        $id = $coloration['id'] ?? NULL;
        $validId = is_string($id) && $this->isValidId($id);
        if ($validId) {
          if (isset($ids[$id])) {
            $errors[] = [
              'path' => $entryPath . '.id',
              'message' => $source . ' repeats palette ID ' . $id . '.',
            ];
          }
          else {
            $ids[$id] = TRUE;
          }
        }
        $colorationErrors = $this->validateColoration(
          $coloration,
          $semanticNames,
          $entryPath,
          $validId ? $source . ':' . $id : $source . '.' . $entryPath,
        );
        foreach ($colorationErrors as $error) {
          $errors[] = $error;
        }
      }
    }

    $defaultColoration = $pack['defaultColoration'] ?? NULL;
    if (!is_string($defaultColoration) || !isset($ids[$defaultColoration])) {
      $errors[] = [
        'path' => 'defaultColoration',
        'message' => $source . '.defaultColoration must identify a palette in the pack.',
      ];
    }

    $defaultTheme = $pack['defaultTheme'] ?? NULL;
    if (!is_string($defaultTheme) || !in_array($defaultTheme, PaletteConstants::MODES, TRUE)) {
      $errors[] = [
        'path' => 'defaultTheme',
        'message' => $source . '.defaultTheme must be light or dark.',
      ];
    }

    return $errors;
  }

  /**
   * Validates a standalone coloration object.
   *
   * @param array<string, mixed> $coloration
   *   Decoded coloration object.
   * @param list<string> $semanticTokenNames
   *   Semantic token names from the enclosing pack to guard against collisions.
   * @param string $path
   *   JSONPath prefix for errors.
   * @param string|null $location
   *   Optional readable location prefix.
   *
   * @return list<array{path: string, message: string}>
   *   List of validation errors (empty when valid).
   */
  public function validateColoration(
    array $coloration,
    array $semanticTokenNames = [],
    string $path = '$',
    ?string $location = NULL,
  ): array {
    $errors = [];
    if (array_is_list($coloration)) {
      $errors[] = [
        'path' => $path,
        'message' => ($location ?? $path) . ' must be an object.',
      ];
      return $errors;
    }

    $id = $coloration['id'] ?? NULL;
    $validId = is_string($id) && $this->isValidId($id);
    $loc = $location ?? ($validId ? 'coloration:' . $id : 'coloration');
    $prefix = $path === '$' ? '' : $path . '.';

    if (!$validId) {
      $errors[] = [
        'path' => $prefix . 'id',
        'message' => $loc . '.id has an invalid palette ID.',
      ];
    }

    $this->validateRequiredText(
      $coloration['label'] ?? NULL,
      $prefix . 'label',
      $loc . '.label',
      PaletteConstants::MAX_LABEL_LENGTH,
      $errors,
    );

    foreach (['inspiration', 'source'] as $noteField) {
      if (array_key_exists($noteField, $coloration)) {
        $this->validateRequiredText(
          $coloration[$noteField],
          $prefix . $noteField,
          $loc . '.' . $noteField,
          PaletteConstants::MAX_NOTE_LENGTH,
          $errors,
        );
      }
    }

    $semanticSet = array_fill_keys(
      $semanticTokenNames !== [] ? $semanticTokenNames : PaletteConstants::SEMANTIC_TOKENS,
      TRUE,
    );

    foreach (PaletteConstants::MODES as $mode) {
      $modeMap = $coloration[$mode] ?? NULL;
      $this->validateColorMap(
        $modeMap,
        PaletteConstants::INTERFACE_TOKENS,
        $prefix . $mode,
        $loc . '.' . $mode,
        $errors,
      );
      if ($this->isRecord($modeMap)) {
        foreach (array_keys($modeMap) as $token) {
          $tokenName = (string) $token;
          if (isset($semanticSet[$tokenName])) {
            $errors[] = [
              'path' => $prefix . $mode . '.' . $tokenName,
              'message' => sprintf(
                '%s.%s.%s conflicts with a shared semantic color.',
                $loc,
                $mode,
                $tokenName,
              ),
            ];
          }
        }
      }
    }

    $pop = $coloration['pop'] ?? NULL;
    if (!is_array($pop) || !array_is_list($pop) || $pop === []) {
      $errors[] = [
        'path' => $prefix . 'pop',
        'message' => $loc . '.pop must be a nonempty array.',
      ];
    }
    elseif (count($pop) > PaletteConstants::MAX_POP_SWATCHES) {
      $errors[] = [
        'path' => $prefix . 'pop',
        'message' => sprintf(
          '%s.pop exceeds the maximum of %d swatches.',
          $loc,
          PaletteConstants::MAX_POP_SWATCHES,
        ),
      ];
    }
    else {
      foreach ($pop as $swatchIndex => $swatch) {
        $swatchPath = $prefix . 'pop[' . $swatchIndex . ']';
        $swatchLoc = $loc . '.pop[' . $swatchIndex . ']';
        if (!$this->isRecord($swatch)) {
          $errors[] = [
            'path' => $swatchPath,
            'message' => $swatchLoc . ' must be an object.',
          ];
          continue;
        }
        $this->validateRequiredText(
          $swatch['label'] ?? NULL,
          $swatchPath . '.label',
          $swatchLoc . '.label',
          PaletteConstants::MAX_LABEL_LENGTH,
          $errors,
        );
        $hex = $swatch['hex'] ?? NULL;
        if (!is_string($hex) || !$this->isValidHex($hex)) {
          $errors[] = [
            'path' => $swatchPath . '.hex',
            'message' => $swatchLoc . '.hex must be a #RGB or #RRGGBB color.',
          ];
        }
      }
    }

    return $errors;
  }

  /**
   * Scans raw JSON text for duplicate keys within the same JSON object.
   *
   * @param string $json
   *   Syntactically valid JSON text.
   *
   * @return list<string>
   *   JSONPath strings for any duplicate object keys encountered.
   */
  public function findDuplicateKeyPaths(string $json): array {
    $length = strlen($json);
    $index = 0;
    $duplicates = [];
    // Stack frames: ['type' => 'object'|'array', 'path' => string, ...].
    $stack = [];

    while ($index < $length) {
      $char = $json[$index];

      // Skip JSON whitespace.
      if ($char === ' ' || $char === "\t" || $char === "\n" || $char === "\r") {
        $index++;
        continue;
      }

      if ($char === '{') {
        $path = $this->currentContainerPath($stack);
        $stack[] = [
          'type' => 'object',
          'path' => $path,
          'keys' => [],
          'expectKey' => TRUE,
          'currentKey' => NULL,
        ];
        $index++;
        continue;
      }

      if ($char === '[') {
        $path = $this->currentContainerPath($stack);
        $stack[] = [
          'type' => 'array',
          'path' => $path,
          'index' => 0,
        ];
        $index++;
        continue;
      }

      if ($char === '}' || $char === ']') {
        array_pop($stack);
        if ($stack !== []) {
          $topIdx = count($stack) - 1;
          if ($stack[$topIdx]['type'] === 'object') {
            $stack[$topIdx]['expectKey'] = FALSE;
          }
        }
        $index++;
        continue;
      }

      if ($char === ':') {
        if ($stack !== []) {
          $topIdx = count($stack) - 1;
          if ($stack[$topIdx]['type'] === 'object') {
            $stack[$topIdx]['expectKey'] = FALSE;
          }
        }
        $index++;
        continue;
      }

      if ($char === ',') {
        if ($stack !== []) {
          $topIdx = count($stack) - 1;
          if ($stack[$topIdx]['type'] === 'object') {
            $stack[$topIdx]['expectKey'] = TRUE;
            $stack[$topIdx]['currentKey'] = NULL;
          }
          else {
            $stack[$topIdx]['index']++;
          }
        }
        $index++;
        continue;
      }

      if ($char === '"') {
        $start = $index;
        $index++;
        while ($index < $length) {
          $c = $json[$index];
          if ($c === '\\') {
            $index += 2;
            continue;
          }
          if ($c === '"') {
            $index++;
            break;
          }
          $index++;
        }
        $rawString = substr($json, $start, $index - $start);

        if ($stack !== []) {
          $topIdx = count($stack) - 1;
          if ($stack[$topIdx]['type'] === 'object' && $stack[$topIdx]['expectKey']) {
            $decodedKey = json_decode($rawString, TRUE);
            $keyString = is_string($decodedKey) ? $decodedKey : $rawString;
            $keyPath = $stack[$topIdx]['path'] . '.' . $keyString;
            if (isset($stack[$topIdx]['keys'][$keyString])) {
              $duplicates[] = $keyPath;
            }
            $stack[$topIdx]['keys'][$keyString] = TRUE;
            $stack[$topIdx]['currentKey'] = $keyString;
            $stack[$topIdx]['expectKey'] = FALSE;
          }
        }
        continue;
      }

      // Skip primitive tokens (numbers, true, false, null).
      $index++;
    }

    return $duplicates;
  }

  /**
   * Computes the JSONPath for a newly opened nested container.
   *
   * @param list<array<string, mixed>> $stack
   *   Active container stack.
   */
  private function currentContainerPath(array $stack): string {
    if ($stack === []) {
      return '$';
    }
    $top = $stack[count($stack) - 1];
    if ($top['type'] === 'object') {
      $key = $top['currentKey'];
      return is_string($key) ? $top['path'] . '.' . $key : $top['path'];
    }
    return $top['path'] . '[' . $top['index'] . ']';
  }

  /**
   * Validates a color token map against required keys, names, and hex format.
   *
   * @param mixed $value
   *   Candidate color map.
   * @param list<string> $requiredTokens
   *   Required token names.
   * @param string $path
   *   JSONPath prefix.
   * @param string $location
   *   Readable location label.
   * @param list<array{path: string, message: string}> $errors
   *   Error collector passed by reference.
   */
  private function validateColorMap(
    mixed $value,
    array $requiredTokens,
    string $path,
    string $location,
    array &$errors,
  ): void {
    if (!$this->isRecord($value)) {
      $errors[] = [
        'path' => $path,
        'message' => $location . ' must be an object.',
      ];
      return;
    }

    foreach ($requiredTokens as $required) {
      if (!array_key_exists($required, $value)) {
        $errors[] = [
          'path' => $path . '.' . $required,
          'message' => sprintf('%s is missing the required color %s.', $location, $required),
        ];
      }
    }

    foreach ($value as $token => $hex) {
      $tokenName = (string) $token;
      if (
        strlen($tokenName) > PaletteConstants::MAX_TOKEN_LENGTH
        || preg_match(PaletteConstants::TOKEN_PATTERN, $tokenName) !== 1
      ) {
        $errors[] = [
          'path' => $path . '.' . $tokenName,
          'message' => sprintf('%s has an invalid token name: %s.', $location, $tokenName),
        ];
      }
      if ($this->isReservedToken($tokenName)) {
        $errors[] = [
          'path' => $path . '.' . $tokenName,
          'message' => sprintf(
            '%s.%s is reserved for generated CSS aliases or pop colors.',
            $location,
            $tokenName,
          ),
        ];
      }
      if (!is_string($hex) || !$this->isValidHex($hex)) {
        $errors[] = [
          'path' => $path . '.' . $tokenName,
          'message' => sprintf('%s.%s must be a #RGB or #RRGGBB color.', $location, $tokenName),
        ];
      }
    }
  }

  /**
   * Validates a required non-empty plain-text field.
   *
   * @param mixed $value
   *   Candidate string.
   * @param string $path
   *   JSONPath string.
   * @param string $location
   *   Readable location label.
   * @param int $maxLength
   *   Maximum character length.
   * @param list<array{path: string, message: string}> $errors
   *   Error collector.
   */
  private function validateRequiredText(
    mixed $value,
    string $path,
    string $location,
    int $maxLength,
    array &$errors,
  ): void {
    if (!is_string($value) || trim($value) === '') {
      $errors[] = [
        'path' => $path,
        'message' => $location . ' must be a nonempty string.',
      ];
      return;
    }
    if (mb_strlen($value) > $maxLength) {
      $errors[] = [
        'path' => $path,
        'message' => sprintf('%s exceeds the %d character limit.', $location, $maxLength),
      ];
    }
    if ($this->containsDisallowedControlChars($value)) {
      $errors[] = [
        'path' => $path,
        'message' => $location . ' contains disallowed control characters.',
      ];
    }
  }

  /**
   * Validates an optional string field if present.
   *
   * @param mixed $value
   *   Candidate value.
   * @param string $path
   *   JSONPath string.
   * @param string $location
   *   Readable location label.
   * @param int $maxLength
   *   Maximum character length.
   * @param list<array{path: string, message: string}> $errors
   *   Error collector.
   */
  private function validateOptionalText(
    mixed $value,
    string $path,
    string $location,
    int $maxLength,
    array &$errors,
  ): void {
    if (!is_string($value)) {
      $errors[] = [
        'path' => $path,
        'message' => $location . ' must be a string.',
      ];
      return;
    }
    if (mb_strlen($value) > $maxLength) {
      $errors[] = [
        'path' => $path,
        'message' => sprintf('%s exceeds the %d character limit.', $location, $maxLength),
      ];
    }
    if ($this->containsDisallowedControlChars($value)) {
      $errors[] = [
        'path' => $path,
        'message' => $location . ' contains disallowed control characters.',
      ];
    }
  }

  /**
   * Detects non-pack Zevarix JSON formats (DTCG tokens or catalog index).
   *
   * @param array<string, mixed> $decoded
   *   Root decoded JSON object.
   *
   * @return array{path: string, message: string}|null
   *   Actionable error when an unsupported format is detected, else NULL.
   */
  private function detectUnsupportedFormat(array $decoded): ?array {
    if (
      !isset($decoded['colorations'])
      && (
        array_key_exists('$type', $decoded)
        || array_key_exists('$value', $decoded)
        || (isset($decoded['palettes']) && isset($decoded['status']))
      )
    ) {
      return [
        'path' => '$',
        'message' => 'DTCG design token files (*.tokens.json) are not supported for direct import. Upload a Zevarix Themes pack (themes.json) or Workbench export (*.themes.json) instead.',
      ];
    }

    if (!isset($decoded['colorations']) && isset($decoded['collections'])) {
      return [
        'path' => '$',
        'message' => 'Zevarix catalog index files (catalog.json / collections.json) are not palette packs. Upload an individual collection themes.json or Workbench export (*.themes.json) instead.',
      ];
    }

    return NULL;
  }

  /**
   * Recursively counts JSON nodes and aborts once MAX_JSON_NODES is exceeded.
   *
   * @param mixed $node
   *   Current JSON value.
   * @param int $count
   *   Running count passed by reference.
   */
  private function countNodes(mixed $node, int &$count): bool {
    $count++;
    if ($count > PaletteConstants::MAX_JSON_NODES) {
      return FALSE;
    }
    if (is_array($node)) {
      foreach ($node as $child) {
        if (!$this->countNodes($child, $count)) {
          return FALSE;
        }
      }
    }
    return TRUE;
  }

  /**
   * Rejects prototype-pollution keys anywhere in a decoded JSON structure.
   *
   * @param array<mixed> $data
   *   Decoded array.
   * @param string $path
   *   Current JSONPath.
   * @param list<array{path: string, message: string}> $errors
   *   Error collector.
   */
  private function rejectUnsafeKeys(array $data, string $path, array &$errors): void {
    foreach ($data as $key => $value) {
      if (is_string($key)) {
        $childPath = $path . '.' . $key;
        if ($key === '__proto__' || $key === 'constructor' || $key === 'prototype') {
          $errors[] = [
            'path' => $childPath,
            'message' => sprintf('Disallowed key "%s" at %s.', $key, $childPath),
          ];
          continue;
        }
      }
      else {
        $childPath = $path . '[' . $key . ']';
      }
      if (is_array($value)) {
        $this->rejectUnsafeKeys($value, $childPath, $errors);
      }
    }
  }

  /**
   * Checks whether a string contains disallowed C0/C1/Unicode control chars.
   */
  private function containsDisallowedControlChars(string $value): bool {
    return preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{0080}-\x{009F}\x{2028}\x{2029}]/u', $value) === 1;
  }

  /**
   * Checks whether a value is a non-list associative array (JSON object).
   */
  private function isRecord(mixed $value): bool {
    return is_array($value) && ($value === [] || !array_is_list($value));
  }

}
