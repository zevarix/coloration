<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Immutable result of importing a Zevarix Themes JSON payload.
 */
final readonly class PaletteImportResult {

  /**
   * Constructs a PaletteImportResult.
   *
   * @param list<PaletteDefinition> $palettes
   *   Validated palette definitions extracted from the JSON input.
   * @param list<array{path: string, message: string}> $errors
   *   Validation errors, empty when valid.
   * @param bool $usedDefaultSemantic
   *   TRUE when importing a bare coloration fell back to canonical semantics.
   * @param string|null $packName
   *   Originating pack name when imported from a pack.
   * @param string|null $packVersion
   *   Originating pack version when imported from a pack.
   * @param string|null $defaultColoration
   *   Pack defaultColoration ID when available.
   * @param string|null $defaultTheme
   *   Pack defaultTheme ('light' or 'dark') when available.
   */
  public function __construct(
    public array $palettes = [],
    public array $errors = [],
    public bool $usedDefaultSemantic = FALSE,
    public ?string $packName = NULL,
    public ?string $packVersion = NULL,
    public ?string $defaultColoration = NULL,
    public ?string $defaultTheme = NULL,
  ) {}

  /**
   * Returns TRUE when import succeeded without errors.
   */
  public function isValid(): bool {
    return $this->errors === [] && $this->palettes !== [];
  }

  /**
   * Indexes imported palettes by their kebab-case ID.
   *
   * @return array<string, PaletteDefinition>
   *   Palettes keyed by ID.
   */
  public function indexedById(): array {
    $indexed = [];
    foreach ($this->palettes as $palette) {
      $indexed[$palette->id] = $palette;
    }
    return $indexed;
  }

}
