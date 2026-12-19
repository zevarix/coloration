<?php

declare(strict_types=1);

namespace Drupal\coloration\Palette;

/**
 * Computes W3C WCAG 2.2 relative luminance and contrast ratio advisories.
 */
final readonly class ContrastAdvisor {

  /**
   * WCAG 2.2 AA normal text contrast ratio threshold.
   */
  public const float THRESHOLD_AA = 4.5;

  /**
   * WCAG 2.2 AAA normal text contrast ratio threshold.
   */
  public const float THRESHOLD_AAA = 7.0;

  /**
   * WCAG 2.2 AA large text / UI component contrast ratio threshold.
   */
  public const float THRESHOLD_AA_LARGE = 3.0;

  /**
   * Canonical foreground/background pairs evaluated in both modes.
   *
   * @var list<array{id: string, label: string, foreground: string, background: string}>
   */
  public const array CANONICAL_PAIRS = [
    [
      'id' => 'ink-on-ground',
      'label' => 'Primary text on ground',
      'foreground' => 'ink',
      'background' => 'ground',
    ],
    [
      'id' => 'ink-on-card',
      'label' => 'Primary text on card',
      'foreground' => 'ink',
      'background' => 'card',
    ],
    [
      'id' => 'ink-on-panel',
      'label' => 'Primary text on panel',
      'foreground' => 'ink',
      'background' => 'panel',
    ],
    [
      'id' => 'ink-2-on-ground',
      'label' => 'Secondary text on ground',
      'foreground' => 'ink-2',
      'background' => 'ground',
    ],
    [
      'id' => 'ink-2-on-card',
      'label' => 'Secondary text on card',
      'foreground' => 'ink-2',
      'background' => 'card',
    ],
    [
      'id' => 'ink-3-on-ground',
      'label' => 'Muted text on ground',
      'foreground' => 'ink-3',
      'background' => 'ground',
    ],
    [
      'id' => 'ink-3-on-card',
      'label' => 'Muted text on card',
      'foreground' => 'ink-3',
      'background' => 'card',
    ],
    [
      'id' => 'on-ink-on-ink',
      'label' => 'Primary button label',
      'foreground' => 'on-ink',
      'background' => 'ink',
    ],
    [
      'id' => 'on-ink-on-ink-hover',
      'label' => 'Primary button hover label',
      'foreground' => 'on-ink',
      'background' => 'ink-hover',
    ],
    [
      'id' => 'sidebar-text-on-sidebar',
      'label' => 'Sidebar text',
      'foreground' => 'sidebar-text',
      'background' => 'sidebar',
    ],
    [
      'id' => 'side-strong-on-sidebar',
      'label' => 'Sidebar emphasis',
      'foreground' => 'side-strong',
      'background' => 'sidebar',
    ],
    [
      'id' => 'red-dark-on-red-soft',
      'label' => 'Error message',
      'foreground' => 'red-dark',
      'background' => 'red-soft',
    ],
    [
      'id' => 'green-dark-on-green-bg',
      'label' => 'Success message',
      'foreground' => 'green-dark',
      'background' => 'green-bg',
    ],
    [
      'id' => 'amber-on-amber-bg',
      'label' => 'Warning message',
      'foreground' => 'amber',
      'background' => 'amber-bg',
    ],
    [
      'id' => 'info-on-info-bg',
      'label' => 'Info message',
      'foreground' => 'info',
      'background' => 'info-bg',
    ],
  ];

  /**
   * Computes W3C WCAG 2.2 relative luminance (0.0 .. 1.0) for a hex color.
   *
   * Automatically expands #RGB to #RRGGBB.
   */
  public function relativeLuminance(string $hex): float {
    $expanded = PaletteDefinition::expandHex($hex);
    $red = hexdec(substr($expanded, 1, 2)) / 255.0;
    $green = hexdec(substr($expanded, 3, 2)) / 255.0;
    $blue = hexdec(substr($expanded, 5, 2)) / 255.0;

    return 0.2126 * $this->linearizeChannel($red)
      + 0.7152 * $this->linearizeChannel($green)
      + 0.0722 * $this->linearizeChannel($blue);
  }

  /**
   * Computes WCAG 2.2 contrast ratio (1.0 .. 21.0) between two hex colors.
   */
  public function contrastRatio(string $foregroundHex, string $backgroundHex): float {
    $l1 = $this->relativeLuminance($foregroundHex);
    $l2 = $this->relativeLuminance($backgroundHex);
    $lighter = max($l1, $l2);
    $darker = min($l1, $l2);
    return ($lighter + 0.05) / ($darker + 0.05);
  }

  /**
   * Evaluates all canonical contrast pairs in both light and dark modes.
   *
   * Threshold checks use unrounded ratios so 4.49:1 is never falsely passed.
   *
   * @param PaletteDefinition $palette
   *   Palette to analyze.
   *
   * @return array<string, list<array<string, mixed>>>
   *   Detailed pair evaluations grouped by mode.
   */
  public function analyze(PaletteDefinition $palette): array {
    $report = ['light' => [], 'dark' => []];

    foreach (PaletteConstants::MODES as $mode) {
      $tokens = $palette->tokensForMode($mode);
      foreach (self::CANONICAL_PAIRS as $pair) {
        $fgHex = $tokens[$pair['foreground']];
        $bgHex = $tokens[$pair['background']];
        $ratio = $this->contrastRatio($fgHex, $bgHex);
        $passesAaa = $ratio >= self::THRESHOLD_AAA;
        $passesAa = $ratio >= self::THRESHOLD_AA;
        $passesLarge = $ratio >= self::THRESHOLD_AA_LARGE;

        $level = match (TRUE) {
          $passesAaa => 'AAA',
          $passesAa => 'AA',
          $passesLarge => 'AA Large',
          default => 'Fail',
        };

        $report[$mode][] = [
          'id' => $pair['id'],
          'label' => $pair['label'],
          'foreground_token' => '--' . $pair['foreground'],
          'background_token' => '--' . $pair['background'],
          'foreground_hex' => $fgHex,
          'background_hex' => $bgHex,
          'ratio' => $ratio,
          'formatted' => sprintf('%.2f:1', $ratio),
          'level' => $level,
          'passes_aa' => $passesAa,
          'passes_aaa' => $passesAaa,
          'passes_large' => $passesLarge,
        ];
      }
    }

    return $report;
  }

  /**
   * Produces an aggregate advisory summary for admin UI display.
   *
   * @param PaletteDefinition $palette
   *   Palette to summarize.
   *
   * @return array<string, mixed>
   *   Summary counts alongside full per-mode details.
   */
  public function summarize(PaletteDefinition $palette): array {
    $details = $this->analyze($palette);
    $lightPassed = 0;
    foreach ($details['light'] as $item) {
      if ($item['passes_aa']) {
        $lightPassed++;
      }
    }
    $darkPassed = 0;
    foreach ($details['dark'] as $item) {
      if ($item['passes_aa']) {
        $darkPassed++;
      }
    }
    $perMode = count(self::CANONICAL_PAIRS);
    $total = $perMode * 2;
    $passed = $lightPassed + $darkPassed;

    return [
      'total' => $total,
      'passed_aa' => $passed,
      'advisories' => $total - $passed,
      'light_passed_aa' => $lightPassed,
      'dark_passed_aa' => $darkPassed,
      'pairs_per_mode' => $perMode,
      'details' => $details,
    ];
  }

  /**
   * Converts an sRGB channel [0, 1] into linear RGB luminance space.
   */
  private function linearizeChannel(float $channel): float {
    if ($channel <= 0.04045) {
      return $channel / 12.92;
    }
    return (($channel + 0.055) / 1.055) ** 2.4;
  }

}
