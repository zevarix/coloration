<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Authoritative constants for the Zevarix Themes v2.0.0 palette contract.
 */
final class PaletteConstants {

  /**
   * Pattern for globally unique kebab-case palette IDs.
   */
  public const string ID_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

  /**
   * Pattern for valid CSS custom property token names.
   */
  public const string TOKEN_PATTERN = '/^[a-z][a-z0-9-]*$/D';

  /**
   * Strict pattern for #RGB or #RRGGBB hexadecimal colors (no alpha).
   */
  public const string HEX_PATTERN = '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD';

  /**
   * Pattern matching reserved pop swatch token names.
   */
  public const string POP_RESERVED_PATTERN = '/^pop-\d+$/D';

  /**
   * Maximum JSON import payload size in bytes (1 MiB).
   */
  public const int MAX_IMPORT_BYTES = 1_048_576;

  /**
   * Maximum JSON nesting depth allowed during decoding.
   */
  public const int MAX_JSON_DEPTH = 32;

  /**
   * Maximum recursive JSON node count allowed during validation.
   */
  public const int MAX_JSON_NODES = 16_000;

  /**
   * Maximum palettes allowed in a single imported pack.
   */
  public const int MAX_PALETTES_PER_PACK = 256;

  /**
   * Maximum decorative pop swatches allowed per palette.
   */
  public const int MAX_POP_SWATCHES = 256;

  /**
   * Maximum palette ID length.
   */
  public const int MAX_ID_LENGTH = 128;

  /**
   * Maximum custom token name length.
   */
  public const int MAX_TOKEN_LENGTH = 64;

  /**
   * Maximum human-readable label length.
   */
  public const int MAX_LABEL_LENGTH = 200;

  /**
   * Maximum inspiration or source note length.
   */
  public const int MAX_NOTE_LENGTH = 4_000;

  /**
   * Valid color modes for palette token maps.
   *
   * @var list<string>
   */
  public const array MODES = ['light', 'dark'];

  /**
   * Valid site and visitor appearance preference modes.
   *
   * @var list<string>
   */
  public const array PREFERENCES = ['system', 'light', 'dark'];

  /**
   * Reserved token names generated automatically as CSS aliases.
   *
   * @var list<string>
   */
  public const array RESERVED_TOKENS = [
    'accent',
    'accent-hover',
    'accent-soft',
  ];

  /**
   * The 20 required interface tokens per light and dark mode.
   *
   * @var list<string>
   */
  public const array INTERFACE_TOKENS = [
    'ground',
    'card',
    'panel',
    'ink',
    'ink-2',
    'ink-3',
    'line',
    'line-2',
    'sidebar',
    'sidebar-2',
    'sidebar-text',
    'track',
    'on-ink',
    'ink-hover',
    'switch-off-bg',
    'side-ink',
    'side-strong',
    'side-dim',
    'side-line',
    'detail',
  ];

  /**
   * The 12 required shared semantic tokens per light and dark mode.
   *
   * @var list<string>
   */
  public const array SEMANTIC_TOKENS = [
    'red',
    'red-dark',
    'red-soft',
    'amber',
    'amber-bg',
    'amber-line',
    'green',
    'green-dark',
    'green-bg',
    'info',
    'info-bg',
    'info-line',
  ];

  /**
   * Canonical default semantic tokens (Nature / Materials / Audio set).
   *
   * Used only as a fallback when importing a bare coloration object without a
   * pack semantic wrapper.
   *
   * @var array{light: array<string, string>, dark: array<string, string>}
   */
  public const array DEFAULT_SEMANTIC = [
    'light' => [
      'red' => '#a92a25',
      'red-dark' => '#87211d',
      'red-soft' => '#fcebe8',
      'amber' => '#7d5600',
      'amber-bg' => '#fff3d6',
      'amber-line' => '#b08028',
      'green' => '#24633c',
      'green-dark' => '#1a4f2c',
      'green-bg' => '#e7f3e9',
      'info' => '#225c9e',
      'info-bg' => '#e8f0fc',
      'info-line' => '#4e7faf',
    ],
    'dark' => [
      'red' => '#ffa59d',
      'red-dark' => '#e97870',
      'red-soft' => '#3b2025',
      'amber' => '#edc56d',
      'amber-bg' => '#352b15',
      'amber-line' => '#9e7d38',
      'green' => '#8dd4a4',
      'green-dark' => '#67b780',
      'green-bg' => '#182f24',
      'info' => '#a7c8ff',
      'info-bg' => '#1b2b45',
      'info-line' => '#587fb7',
    ],
  ];

}
