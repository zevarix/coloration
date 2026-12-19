<?php

declare(strict_types=1);

namespace Drupal\Tests\coloration\Functional;

use Drupal\coloration\Palette\PaletteConstants;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies Coloration installation, theme settings import, and HTML output.
 */
#[Group('coloration')]
#[RunTestsInSeparateProcesses]
final class ColorationInstallationTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'coloration';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * Verifies default installation renders attributes, boot JS, and CSS tokens.
   */
  public function testDefaultInstallationRendersPaletteTokens(): void {
    $this->drupalGet('<front>');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    // Root HTML attributes match coloration.settings.yml defaults.
    $assert->elementAttributeContains('css', 'html', 'data-coloration', 'slate');
    $assert->elementAttributeContains('css', 'html', 'data-theme-preference', 'system');
    $assert->elementAttributeContains('css', 'html', 'data-theme-switch', '1');
    $assert->elementAttributeContains('css', 'html', 'data-coloration-choices', 'slate');

    // Inline serialized palette tokens and unescaped boot script exist in head.
    $assert->responseContains('<script>(function(){var r=document.documentElement');
    $assert->responseNotContains('&amp;&amp;window.matchMedia');
    $assert->responseContains('data-coloration-tokens');
    $assert->responseContains('--ground:#e9eef1');
    $assert->responseContains('--accent:var(--ink)');
    $assert->responseContains('--accent-soft:color-mix(in srgb, var(--ink) 9%, var(--card))');
    $assert->responseContains('@media (prefers-color-scheme: dark)');

    // Accessible appearance switcher SDC renders on page.
    $assert->elementExists('css', '[data-zevarix-mode-group]');
    $assert->elementExists('css', '[data-zevarix-palette-select]');
  }

  /**
   * Verifies global theme settings are untouched and JSON import saves cleanly.
   */
  public function testThemeSettingsFormImportAndSchemaCompliance(): void {
    $admin = $this->drupalCreateUser(['administer themes']);
    $this->drupalLogin($admin);

    // Global theme settings MUST NOT show Coloration controls.
    $this->drupalGet('admin/appearance/settings');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains('Coloration & Zevarix Themes palettes');

    // Coloration theme settings page loads cleanly with live preview, modal
    // triggers, and offline-by-default catalog browser toggle.
    $this->drupalGet('admin/appearance/settings/coloration');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Coloration & Zevarix Themes palettes');
    $this->assertSession()->pageTextContains('Live palette preview');
    $this->assertSession()->elementExists('css', '[data-coloration-open-contrast="slate"]');
    $this->assertSession()->elementExists('css', '[data-coloration-open-export="slate"]');
    $this->assertSession()->elementExists('css', '[data-coloration-preview-palette="slate"]');
    $this->assertSession()->checkboxNotChecked('coloration_settings[import][allow_remote_catalog]');

    // Prepare a valid custom single-palette Zevarix Themes JSON payload with
    // HTML tags in label and inspiration to prove plain-text escaping (M-1).
    $light = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#f3f1ec');
    $light['ink'] = '#1f2328';
    $light['card'] = '#ffffff';
    $dark = array_fill_keys(PaletteConstants::INTERFACE_TOKENS, '#181a1f');
    $dark['ink'] = '#f0f2f5';
    $dark['card'] = '#22262e';

    $payload = json_encode([
      'version' => '1.0.0',
      'name' => 'functional-custom-colorations',
      'defaultColoration' => 'studio-custom',
      'defaultTheme' => 'light',
      'semantic' => PaletteConstants::DEFAULT_SEMANTIC,
      'colorations' => [
        [
          'id' => 'studio-custom',
          'label' => 'Studio <img src="https://evil.example/beacon.gif"> Custom',
          'inspiration' => 'Imported <a href="https://evil.example">link</a> note.',
          'light' => $light,
          'dark' => $dark,
          'pop' => [['label' => 'Cobalt', 'hex' => '#2b5ea8']],
        ],
      ],
    ], JSON_THROW_ON_ERROR);

    // Step 1: Inspect & validate JSON.
    $this->submitForm([
      'coloration_settings[import][json_text]' => $payload,
    ], 'Inspect & validate JSON');
    $this->assertSession()->pageTextContains('Validated 1 palette');

    // Step 2: Commit staged palette to draft settings.
    $this->submitForm([
      'coloration_settings[import][staged][selected][studio-custom]' => 'studio-custom',
    ], 'Import selected palettes');
    $this->assertSession()->pageTextContains('Studio <img src="https://evil.example/beacon.gif"> Custom');
    // Untrusted HTML must be plain-text escaped, never rendered as raw tags!
    $this->assertSession()->responseNotContains('<img src="https://evil.example/beacon.gif">');
    $this->assertSession()->responseNotContains('<a href="https://evil.example">link</a>');
    $this->assertSession()->responseContains('&lt;img src=&quot;https://evil.example/beacon.gif&quot;&gt;');

    // Step 3: Set as default, pin light mode, and save configuration.
    // Newly imported palette is already checked by default; BrowserTestBase
    // strict ConfigSchemaChecker validates on save.
    $this->submitForm([
      'coloration_settings[defaults][default_mode]' => 'light',
      'coloration_settings[defaults][default_palette]' => 'studio-custom',
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    // Verify stored config has zero transient UI keys and valid custom palette.
    $config = $this->config('coloration.settings');
    $this->assertNull($config->get('coloration_settings'));
    $this->assertSame('light', $config->get('zevarix.default_mode'));
    $this->assertSame('studio-custom', $config->get('zevarix.default_palette'));
    $this->assertSame(
      'Studio <img src="https://evil.example/beacon.gif"> Custom',
      $config->get('zevarix.custom_palettes.studio-custom.label'),
    );

    // Verify frontend immediately renders the newly imported palette & mode.
    $this->drupalGet('<front>');
    $this->assertSession()->elementAttributeContains('css', 'html', 'data-coloration', 'studio-custom');
    $this->assertSession()->elementAttributeContains('css', 'html', 'data-theme', 'light');
    $this->assertSession()->responseContains('--ground:#f3f1ec');
  }

}
