<?php

declare(strict_types=1);

namespace Drupal\coloration\Hook;

use Drupal\coloration\Palette\PaletteCssSerializer;
use Drupal\coloration\Palette\PaletteDefinition;
use Drupal\coloration\Palette\PaletteRepository;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Connects Coloration and subtheme palette configuration to rendered pages.
 */
final class AppearanceHooks {

  use StringTranslationTrait;

  /**
   * Pure PHP palette discovery and selection repository.
   */
  private readonly PaletteRepository $repository;

  /**
   * Pure PHP injection-safe CSS serializer.
   */
  private readonly PaletteCssSerializer $serializer;

  /**
   * Per-request cache of resolved appearance context keyed by theme name.
   *
   * @var array<string, array{
   *   theme: string,
   *   default_mode: string,
   *   allow_mode_switch: bool,
   *   allow_palette_switch: bool,
   *   default_palette: ?PaletteDefinition,
   *   enabled_palettes: list<PaletteDefinition>,
   *   cacheable_configs: list<\Drupal\Core\Config\ImmutableConfig>,
   * }>
   */
  private array $resolvedContext = [];

  /**
   * Constructs AppearanceHooks.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeManagerInterface $themeManager,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
    $this->repository = new PaletteRepository();
    $this->serializer = new PaletteCssSerializer();
  }

  /**
   * Injects root data attributes, pre-paint bootstrap JS, and palette CSS.
   *
   * @param array<mixed> $variables
   *   Template variables for html.html.twig.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $context = $this->resolveContext();
    $cacheability = CacheableMetadata::createFromRenderArray($variables);
    foreach ($context['cacheable_configs'] as $config) {
      $cacheability->addCacheableDependency($config);
    }
    $cacheability->applyTo($variables);

    $defaultPalette = $context['default_palette'];
    if ($defaultPalette === NULL) {
      return;
    }

    $enabledPalettes = $context['enabled_palettes'];
    $defaultMode = $context['default_mode'];
    $allowModeSwitch = $context['allow_mode_switch'];
    $allowPaletteSwitch = $context['allow_palette_switch'] && count($enabledPalettes) > 1;

    $variables['html_attributes']['data-coloration'] = $defaultPalette->id;
    $variables['html_attributes']['data-theme-preference'] = $defaultMode;
    $variables['html_attributes']['data-storage-prefix'] = $context['theme'];

    if ($defaultMode !== 'system') {
      $variables['html_attributes']['data-theme'] = $defaultMode;
    }
    if ($allowModeSwitch) {
      $variables['html_attributes']['data-theme-switch'] = '1';
    }
    if ($allowPaletteSwitch) {
      $choices = array_map(
        static fn(PaletteDefinition $palette): string => $palette->id,
        $enabledPalettes,
      );
      $variables['html_attributes']['data-coloration-choices'] = implode(' ', $choices);
    }

    // Attach bootstrap script and appearance behavior only when needed.
    if ($defaultMode === 'system' || $allowModeSwitch || $allowPaletteSwitch) {
      $variables['#attached']['library'][] = 'coloration/appearance';
      $variables['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'script',
          '#value' => Markup::create($this->buildBootstrapScript()),
          '#weight' => -100,
        ],
        'coloration_appearance_bootstrap',
      ];
    }

    // Serialize ONLY enabled palettes into inline <style> before stylesheets.
    $css = $this->serializer->serialize(
      $enabledPalettes,
      $defaultPalette->id,
      $defaultMode,
    );
    if ($css !== '') {
      $variables['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'style',
          '#value' => Markup::create($css),
          '#weight' => -90,
          '#attributes' => ['data-coloration-tokens' => ''],
        ],
        'coloration_palette_tokens',
      ];
    }
  }

  /**
   * Exposes appearance switcher variables and SDC render array to page Twig.
   *
   * @param array<mixed> $variables
   *   Template variables for page.html.twig.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $context = $this->resolveContext();
    $cacheability = CacheableMetadata::createFromRenderArray($variables);
    foreach ($context['cacheable_configs'] as $config) {
      $cacheability->addCacheableDependency($config);
    }
    $cacheability->applyTo($variables);

    $defaultPalette = $context['default_palette'];
    $enabledPalettes = $context['enabled_palettes'];
    $allowPaletteSwitch = $context['allow_palette_switch'] && count($enabledPalettes) > 1;
    $allowModeSwitch = $context['allow_mode_switch'];

    $paletteData = [];
    foreach ($enabledPalettes as $palette) {
      $paletteData[] = [
        'id' => $palette->id,
        'label' => $palette->label,
        'inspiration' => $palette->inspiration ?? '',
        'pop' => $palette->pop,
        'swatches' => [
          'light_ground' => $palette->light['ground'],
          'light_card' => $palette->light['card'],
          'light_ink' => $palette->light['ink'],
          'dark_ground' => $palette->dark['ground'],
          'dark_ink' => $palette->dark['ink'],
        ],
      ];
    }

    $defaultPaletteId = $defaultPalette !== NULL ? $defaultPalette->id : '';
    $variables['zevarix_palettes'] = $paletteData;
    $variables['zevarix_default_palette'] = $defaultPaletteId;
    $variables['zevarix_default_mode'] = $context['default_mode'];
    $variables['zevarix_allow_mode_switch'] = $allowModeSwitch;
    $variables['zevarix_allow_palette_switch'] = $allowPaletteSwitch;

    if ($allowModeSwitch || $allowPaletteSwitch) {
      $variables['coloration_switcher'] = [
        '#type' => 'component',
        '#component' => 'coloration:appearance-switcher',
        '#props' => [
          'palettes' => $paletteData,
          'default_palette' => $defaultPaletteId,
          'default_mode' => $context['default_mode'],
          'allow_mode_switch' => $allowModeSwitch,
          'allow_palette_switch' => $allowPaletteSwitch,
          'label' => (string) $this->t('Appearance settings'),
        ],
      ];
    }
    else {
      $variables['coloration_switcher'] = [];
    }
  }

  /**
   * Resolves active theme settings, discovered palettes, and cache metadata.
   *
   * @return array<string, mixed>
   *   Resolved appearance context for the active theme.
   */
  private function resolveContext(): array {
    $activeTheme = $this->themeManager->getActiveTheme();
    $themeName = $activeTheme->getName();
    if (isset($this->resolvedContext[$themeName])) {
      return $this->resolvedContext[$themeName];
    }

    $themeConfig = $this->configFactory->get($themeName . '.settings');
    $cacheableConfigs = [$themeConfig];
    $settings = $themeConfig->get('zevarix');

    if (!is_array($settings)) {
      $baseConfig = $this->configFactory->get('coloration.settings');
      if ($themeName !== 'coloration') {
        $cacheableConfigs[] = $baseConfig;
      }
      $baseSettings = $baseConfig->get('zevarix');
      $settings = is_array($baseSettings) ? $baseSettings : [];
    }

    $themePaths = $this->buildThemePathChain($activeTheme);
    $customConfig = is_array($settings['custom_palettes'] ?? NULL)
      ? $settings['custom_palettes']
      : [];
    $allPalettes = $this->repository->discoverAll($themePaths, $customConfig);

    // Allow subthemes or modules to alter discovered palettes.
    $this->themeManager->alter('zevarix_palettes', $allPalettes, $themeName);

    $defaultMode = PaletteRepository::normalizeMode($settings['default_mode'] ?? 'system');
    $allowModeSwitch = (bool) ($settings['allow_visitor_mode_switch'] ?? TRUE);
    $allowPaletteSwitch = (bool) ($settings['allow_visitor_palette_switch'] ?? TRUE);
    $enabledIds = is_array($settings['enabled_palettes'] ?? NULL)
      ? array_values(array_filter($settings['enabled_palettes'], 'is_string'))
      : [];
    $defaultPaletteId = is_string($settings['default_palette'] ?? NULL)
      ? $settings['default_palette']
      : NULL;

    $resolved = $this->repository->resolveActive(
      $allPalettes,
      $enabledIds,
      $defaultPaletteId,
      $allowPaletteSwitch,
    );

    return $this->resolvedContext[$themeName] = [
      'theme' => $themeName,
      'default_mode' => $defaultMode,
      'allow_mode_switch' => $allowModeSwitch,
      'allow_palette_switch' => $allowPaletteSwitch,
      'default_palette' => $resolved['default'],
      'enabled_palettes' => $resolved['enabled'],
      'cacheable_configs' => $cacheableConfigs,
    ];
  }

  /**
   * Builds an ordered theme directory map from root base theme to active theme.
   *
   * @return array<string, string>
   *   Map of theme machine name to filesystem path.
   */
  private function buildThemePathChain(ActiveTheme $activeTheme): array {
    $paths = [];
    foreach (array_reverse($activeTheme->getBaseThemeExtensions()) as $base) {
      $paths[$base->getName()] = $this->resolveFilesystemPath($base->getPath());
    }
    $paths[$activeTheme->getName()] = $this->resolveFilesystemPath($activeTheme->getPath());
    return $paths;
  }

  /**
   * Resolves a Drupal relative extension path to a readable directory path.
   */
  private function resolveFilesystemPath(string $path): string {
    if (is_dir($path)) {
      return $path;
    }
    if (defined('DRUPAL_ROOT')) {
      $candidate = DRUPAL_ROOT . '/' . ltrim($path, '/');
      if (is_dir($candidate)) {
        return $candidate;
      }
    }
    return $path;
  }

  /**
   * Returns the compact, zero-dependency synchronous anti-FOUC boot script.
   */
  private function buildBootstrapScript(): string {
    return '(function(){var r=document.documentElement,d=r.dataset,k=d.storagePrefix||"coloration",m=d.themePreference||"system",p=d.coloration;try{if(d.themeSwitch==="1"){var sm=localStorage.getItem(k+":mode");if(sm==="light"||sm==="dark"||sm==="system")m=sm;}if(d.colorationChoices){var sp=localStorage.getItem(k+":coloration");if(sp&&d.colorationChoices.split(" ").indexOf(sp)!==-1)p=sp;}}catch(e){}d.themePreference=m;d.theme=m==="system"?(window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"):m;if(p)d.coloration=p;})();';
  }

}
