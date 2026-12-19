<?php

declare(strict_types=1);

namespace Drupal\coloration\Hook;

use Drupal\coloration\Palette\ContrastAdvisor;
use Drupal\coloration\Palette\PaletteConstants;
use Drupal\coloration\Palette\PaletteDefinition;
use Drupal\coloration\Palette\PaletteExporter;
use Drupal\coloration\Palette\PaletteImporter;
use Drupal\coloration\Palette\PaletteRepository;
use Drupal\coloration\Palette\PaletteValidator;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Alters theme settings forms for Coloration and all Coloration subthemes.
 */
final class AppearanceFormHooks {

  use StringTranslationTrait;

  /**
   * Wrapper HTML ID used for AJAX refreshes inside the theme settings form.
   */
  private const string WRAPPER_ID = 'coloration-settings-wrapper';

  /**
   * Pure PHP palette services.
   */
  private readonly PaletteValidator $validator;

  /**
   * Pure PHP palette importer.
   */
  private readonly PaletteImporter $importer;

  /**
   * Pure PHP palette exporter.
   */
  private readonly PaletteExporter $exporter;

  /**
   * Pure PHP WCAG 2.2 contrast advisor.
   */
  private readonly ContrastAdvisor $contrastAdvisor;

  /**
   * Pure PHP palette discovery repository.
   */
  private readonly PaletteRepository $repository;

  /**
   * Constructs AppearanceFormHooks.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeExtensionList $themeExtensionList,
    private readonly RequestStack $requestStack,
    private readonly LanguageManagerInterface $languageManager,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
    $this->validator = new PaletteValidator();
    $this->importer = new PaletteImporter($this->validator);
    $this->exporter = new PaletteExporter();
    $this->contrastAdvisor = new ContrastAdvisor();
    $this->repository = new PaletteRepository($this->importer);
  }

  /**
   * Adds Zevarix Themes palette and appearance controls to theme settings.
   *
   * @param array<string, mixed> $form
   *   The theme settings form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  #[Hook('form_system_theme_settings_alter')]
  public function alter(array &$form, FormStateInterface $form_state): void {
    $targetTheme = $this->resolveTargetTheme($form, $form_state);
    if ($targetTheme === NULL) {
      return;
    }

    $themePaths = $this->resolveThemePathChain($targetTheme);
    if (!isset($themePaths['coloration'])) {
      return;
    }

    $settings = $this->loadThemeSettings($targetTheme);
    $bundledPalettes = $this->repository->discoverBundled($themePaths);

    // Initialize working draft of custom palettes in form state once per build.
    $customConfig = $form_state->get('coloration_custom_palettes');
    if (!is_array($customConfig)) {
      $rawCustom = is_array($settings['custom_palettes'] ?? NULL)
        ? $settings['custom_palettes']
        : [];
      $customConfig = [];
      foreach ($rawCustom as $id => $entry) {
        if (is_array($entry) && PaletteDefinition::fromConfigArray((string) $id, $entry) !== NULL) {
          $customConfig[(string) $id] = $entry;
        }
      }
      $form_state->set('coloration_custom_palettes', $customConfig);
    }

    $allPalettes = $this->repository->discoverAll($themePaths, $customConfig);
    $enabledIds = is_array($settings['enabled_palettes'] ?? NULL)
      ? array_values(array_filter($settings['enabled_palettes'], 'is_string'))
      : array_keys($allPalettes);
    $newlyImported = $form_state->get('coloration_newly_imported');
    if (is_array($newlyImported)) {
      foreach ($newlyImported as $importedId) {
        if (is_string($importedId) && isset($allPalettes[$importedId]) && !in_array($importedId, $enabledIds, TRUE)) {
          $enabledIds[] = $importedId;
        }
      }
    }
    $defaultPalette = is_string($settings['default_palette'] ?? NULL)
      ? $settings['default_palette']
      : (string) array_key_first($allPalettes);
    if (!isset($allPalettes[$defaultPalette]) && $allPalettes !== []) {
      $defaultPalette = (string) array_key_first($allPalettes);
    }

    // Track target theme so validate/submit handlers remain theme-agnostic.
    $form_state->set('coloration_target_theme', $targetTheme);
    $form_state->set('coloration_theme_paths', $themePaths);

    $form['#attached']['library'][] = 'coloration/appearance_admin';
    $form['#attributes']['enctype'] = 'multipart/form-data';
    $form['#validate'][] = static::class . ':validateForm';
    $form['#submit'] ??= [];
    array_unshift($form['#submit'], static::class . ':prepareSubmitValues');

    $form['coloration_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Coloration & Zevarix Themes palettes'),
      '#open' => TRUE,
      '#tree' => TRUE,
      '#prefix' => '<div id="' . self::WRAPPER_ID . '">',
      '#suffix' => '</div>',
    ];

    $statusMessage = $form_state->get('coloration_status_message');
    if (is_string($statusMessage) && $statusMessage !== '') {
      $form['coloration_settings']['status_banner'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['messages', 'messages--status'],
          'role' => 'status',
        ],
        'message' => ['#plain_text' => $statusMessage],
      ];
    }

    $importErrors = $form_state->get('coloration_import_errors');
    if (is_array($importErrors) && $importErrors !== []) {
      $items = [];
      foreach ($importErrors as $error) {
        $items[] = sprintf('%s: %s', (string) ($error['path'] ?? '$'), (string) ($error['message'] ?? ''));
      }
      $form['coloration_settings']['error_banner'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['messages', 'messages--error'],
          'role' => 'alert',
        ],
        'heading' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('Palette JSON validation failed:'),
        ],
        'list' => [
          '#theme' => 'item_list',
          '#items' => $items,
        ],
      ];
    }

    $allowRemoteCatalog = (bool) ($settings['allow_remote_catalog'] ?? FALSE);
    $staged = $form_state->get('coloration_staged_import');
    $stagedPalettes = $this->hydrateStagedPalettes($staged);

    $form['coloration_settings']['#attached']['drupalSettings']['colorationAdmin'] = $this->buildAdminPayload(
      $allPalettes,
      $stagedPalettes,
      $defaultPalette,
      PaletteRepository::normalizeMode($settings['default_mode'] ?? 'system'),
      $allowRemoteCatalog,
    );

    $this->buildSiteDefaultsSection(
      $form['coloration_settings'],
      $settings,
      $allPalettes,
      $defaultPalette,
    );
    $this->buildLivePreviewSection(
      $form['coloration_settings'],
      $allPalettes,
      $stagedPalettes,
      $defaultPalette,
      PaletteRepository::normalizeMode($settings['default_mode'] ?? 'system'),
    );
    $this->buildPalettesTableSection(
      $form['coloration_settings'],
      $allPalettes,
      $bundledPalettes,
      $customConfig,
      $enabledIds,
    );
    $this->buildImportSection(
      $form['coloration_settings'],
      $form_state,
      $allPalettes,
      $allowRemoteCatalog,
    );
  }

  /**
   * Validates appearance settings and imported palette selections.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // Skip full save validation when triggered by an internal import/delete
    // button whose limit_validation_errors is scoped.
    $trigger = $form_state->getTriggeringElement();
    $action = $trigger['#coloration_action'] ?? NULL;
    if ($action !== NULL) {
      return;
    }

    $values = $form_state->getValue('coloration_settings');
    if (!is_array($values)) {
      return;
    }

    $defaults = is_array($values['defaults'] ?? NULL) ? $values['defaults'] : [];
    $rows = is_array($values['palettes'] ?? NULL) ? $values['palettes'] : [];

    $enabledIds = $this->extractOrderedEnabledIds($rows);
    if ($enabledIds === []) {
      $form_state->setErrorByName(
        'coloration_settings][palettes',
        $this->t('At least one palette must remain enabled.'),
      );
      return;
    }

    $defaultPalette = (string) ($defaults['default_palette'] ?? '');
    if (!in_array($defaultPalette, $enabledIds, TRUE)) {
      $form_state->setErrorByName(
        'coloration_settings][defaults][default_palette',
        $this->t('The default palette must be enabled in the available palettes table.'),
      );
    }

    $defaultMode = (string) ($defaults['default_mode'] ?? 'system');
    if (!in_array($defaultMode, PaletteConstants::PREFERENCES, TRUE)) {
      $form_state->setErrorByName(
        'coloration_settings][defaults][default_mode',
        $this->t('Select a valid default appearance mode.'),
      );
    }
  }

  /**
   * Normalizes saved values into `zevarix` and strips all transient UI keys.
   *
   * Runs before ThemeSettingsForm::submitForm() so only schema-valid keys are
   * persisted to `<target_theme>.settings`.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function prepareSubmitValues(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValue('coloration_settings');
    if (!is_array($values)) {
      return;
    }

    $defaults = is_array($values['defaults'] ?? NULL) ? $values['defaults'] : [];
    $rows = is_array($values['palettes'] ?? NULL) ? $values['palettes'] : [];
    $customConfig = $form_state->get('coloration_custom_palettes');
    $customConfig = is_array($customConfig) ? $customConfig : [];

    // Re-validate and canonicalize custom palettes before saving to config.
    $cleanCustom = [];
    foreach ($customConfig as $id => $raw) {
      if (!is_array($raw)) {
        continue;
      }
      $definition = PaletteDefinition::fromConfigArray((string) $id, $raw, 'custom');
      if ($definition !== NULL) {
        $cleanCustom[$definition->id] = $definition->toConfigArray();
      }
    }

    $enabledIds = $this->extractOrderedEnabledIds($rows);
    $defaultPalette = (string) ($defaults['default_palette'] ?? '');
    if (!in_array($defaultPalette, $enabledIds, TRUE) && $enabledIds !== []) {
      $defaultPalette = $enabledIds[0];
    }

    $importValues = is_array($values['import'] ?? NULL) ? $values['import'] : [];

    $zevarix = [
      'default_mode' => PaletteRepository::normalizeMode($defaults['default_mode'] ?? 'system'),
      'allow_visitor_mode_switch' => (bool) ($defaults['allow_visitor_mode_switch'] ?? TRUE),
      'default_palette' => $defaultPalette,
      'allow_visitor_palette_switch' => (bool) ($defaults['allow_visitor_palette_switch'] ?? TRUE),
      'allow_remote_catalog' => (bool) ($importValues['allow_remote_catalog'] ?? FALSE),
      'enabled_palettes' => $enabledIds,
      'custom_palettes' => $cleanCustom,
    ];

    $form_state->setValue('zevarix', $zevarix);

    // Ensure langcode exists when saving on a subtheme without install YAML.
    $targetTheme = $form_state->get('coloration_target_theme');
    if (
      is_string($targetTheme)
      && $targetTheme !== ''
      && empty($form_state->getValue('langcode'))
      && empty($this->configFactory->get($targetTheme . '.settings')->get('langcode'))
    ) {
      $form_state->setValue('langcode', $this->languageManager->getDefaultLanguage()->getId());
    }

    // Strip ALL transient UI values so ThemeSettingsForm does not save them.
    $form_state->unsetValue('coloration_settings');
    $form_state->unsetValue('coloration_json_upload');
    $form_state->unsetValue('files');
  }

  /**
   * Submit handler for inspecting pasted or uploaded Zevarix Themes JSON.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function inspectImportSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->set('coloration_status_message', NULL);
    $form_state->set('coloration_import_errors', []);
    $form_state->set('coloration_staged_import', NULL);

    $extracted = $this->extractRawImportJson($form_state);
    if ($extracted['error'] !== NULL) {
      $form_state->set('coloration_import_errors', [
        [
          'path' => '$',
          'message' => $extracted['error'],
        ],
      ]);
      $form_state->setRebuild(TRUE);
      return;
    }

    $rawJson = $extracted['json'];
    if ($rawJson === NULL) {
      $form_state->set('coloration_import_errors', [
        [
          'path' => '$',
          'message' => (string) $this->t('Paste palette JSON or choose a .json file before inspecting.'),
        ],
      ]);
      $form_state->setRebuild(TRUE);
      return;
    }

    $result = $this->importer->importJson($rawJson, 'custom');
    if (!$result->isValid()) {
      $form_state->set('coloration_import_errors', $result->errors);
      $form_state->setRebuild(TRUE);
      return;
    }

    $staged = [];
    foreach ($result->palettes as $palette) {
      $staged[$palette->id] = $palette->toConfigArray();
    }

    $form_state->set('coloration_staged_import', [
      'palettes' => $staged,
      'pack_name' => $result->packName,
      'used_default_semantic' => $result->usedDefaultSemantic,
    ]);
    $firstStaged = array_key_first($staged);
    if (is_string($firstStaged) && $firstStaged !== '') {
      $userInput = $form_state->getUserInput();
      $userInput['coloration_settings']['preview']['toolbar']['palette_wrap']['select'] = $firstStaged;
      $form_state->setUserInput($userInput);
    }
    $form_state->set(
      'coloration_status_message',
      (string) $this->formatPlural(
        count($staged),
        'Validated 1 palette. Review below and select "Import selected palettes" to add it.',
        'Validated @count palettes. Choose which palettes to add below.',
      ),
    );
    $form_state->setRebuild(TRUE);
  }

  /**
   * Submit handler for committing selected palettes from a staged JSON import.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function commitImportSubmit(array &$form, FormStateInterface $form_state): void {
    $staged = $form_state->get('coloration_staged_import');
    if (!is_array($staged) || !is_array($staged['palettes'] ?? NULL)) {
      $form_state->setRebuild(TRUE);
      return;
    }

    $importValues = $form_state->getValue([
      'coloration_settings',
      'import',
      'staged',
    ]);
    $selected = is_array($importValues['selected'] ?? NULL)
      ? array_keys(array_filter($importValues['selected']))
      : array_keys($staged['palettes']);
    $overwrite = !empty($importValues['overwrite_existing']);

    $themePaths = $form_state->get('coloration_theme_paths');
    $themePaths = is_array($themePaths) ? $themePaths : [];
    $customConfig = $form_state->get('coloration_custom_palettes');
    $customConfig = is_array($customConfig) ? $customConfig : [];
    $existingAll = $this->repository->discoverAll($themePaths, $customConfig);

    $added = 0;
    $addedIds = [];
    $skipped = [];
    foreach ($selected as $id) {
      $idKey = (string) $id;
      if (!isset($staged['palettes'][$idKey]) || !is_array($staged['palettes'][$idKey])) {
        continue;
      }
      if (isset($existingAll[$idKey]) && !$overwrite) {
        $skipped[] = $idKey;
        continue;
      }
      $definition = PaletteDefinition::fromConfigArray($idKey, $staged['palettes'][$idKey], 'custom');
      if ($definition !== NULL) {
        $customConfig[$definition->id] = $definition->toConfigArray();
        $addedIds[] = $definition->id;
        $added++;
      }
    }

    $form_state->set('coloration_custom_palettes', $customConfig);
    $previouslyImported = $form_state->get('coloration_newly_imported');
    $newlyImported = is_array($previouslyImported) ? $previouslyImported : [];
    $form_state->set(
      'coloration_newly_imported',
      array_values(array_unique(array_merge($newlyImported, $addedIds))),
    );
    $form_state->set('coloration_staged_import', NULL);
    $form_state->set('coloration_import_errors', []);

    // Clear raw JSON textarea input and mark newly imported palettes enabled.
    $userInput = $form_state->getUserInput();
    if (isset($userInput['coloration_settings']['import']['json_text'])) {
      $userInput['coloration_settings']['import']['json_text'] = '';
    }
    foreach ($addedIds as $addedId) {
      $userInput['coloration_settings']['palettes'][$addedId]['enabled'] = 1;
    }
    if ($addedIds !== []) {
      $userInput['coloration_settings']['preview']['toolbar']['palette_wrap']['select'] = $addedIds[0];
    }
    $form_state->setUserInput($userInput);

    if ($skipped !== []) {
      $form_state->set(
        'coloration_status_message',
        (string) $this->t(
          'Added @added palette(s). Skipped existing ID(s) without overwrite: @skipped. Click "Save configuration" to persist.',
          ['@added' => $added, '@skipped' => implode(', ', $skipped)],
        ),
      );
    }
    else {
      $form_state->set(
        'coloration_status_message',
        (string) $this->t(
          'Added @added palette(s) to this theme. Click "Save configuration" to persist.',
          ['@added' => $added],
        ),
      );
    }

    $form_state->setRebuild(TRUE);
  }

  /**
   * Cancels a staged multi-palette or single-palette import preview.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function cancelImportSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->set('coloration_staged_import', NULL);
    $form_state->set('coloration_import_errors', []);
    $form_state->set('coloration_status_message', (string) $this->t('Import preview cleared.'));
    $form_state->setRebuild(TRUE);
  }

  /**
   * Removes an imported custom palette from the draft configuration.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function deletePaletteSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $paletteId = $trigger['#coloration_palette_id'] ?? NULL;
    if (!is_string($paletteId) || $paletteId === '') {
      $form_state->setRebuild(TRUE);
      return;
    }

    $customConfig = $form_state->get('coloration_custom_palettes');
    if (is_array($customConfig) && isset($customConfig[$paletteId])) {
      unset($customConfig[$paletteId]);
      $form_state->set('coloration_custom_palettes', $customConfig);

      // Remove deleted palette from newly imported draft list and reset
      // default_palette user input if it pointed to the deleted palette.
      $newlyImported = $form_state->get('coloration_newly_imported');
      if (is_array($newlyImported)) {
        $form_state->set(
          'coloration_newly_imported',
          array_values(array_filter(
            $newlyImported,
            static fn(mixed $item): bool => $item !== $paletteId,
          )),
        );
      }

      $themePaths = $form_state->get('coloration_theme_paths');
      $themePaths = is_array($themePaths) ? $themePaths : [];
      $remaining = $this->repository->discoverAll($themePaths, $customConfig);
      $userInput = $form_state->getUserInput();
      unset($userInput['coloration_settings']['palettes'][$paletteId]);
      $submittedDefault = $userInput['coloration_settings']['defaults']['default_palette'] ?? NULL;
      if ($submittedDefault === $paletteId || (is_string($submittedDefault) && !isset($remaining[$submittedDefault]))) {
        $fallbackId = array_key_first($remaining);
        if (is_string($fallbackId)) {
          $userInput['coloration_settings']['defaults']['default_palette'] = $fallbackId;
        }
        else {
          unset($userInput['coloration_settings']['defaults']['default_palette']);
        }
      }
      $submittedPreview = $userInput['coloration_settings']['preview']['toolbar']['palette_wrap']['select'] ?? NULL;
      if ($submittedPreview === $paletteId || (is_string($submittedPreview) && !isset($remaining[$submittedPreview]))) {
        $fallbackPreview = array_key_first($remaining);
        if (is_string($fallbackPreview)) {
          $userInput['coloration_settings']['preview']['toolbar']['palette_wrap']['select'] = $fallbackPreview;
        }
        else {
          unset($userInput['coloration_settings']['preview']['toolbar']['palette_wrap']['select']);
        }
      }
      $form_state->setUserInput($userInput);

      $form_state->set(
        'coloration_status_message',
        (string) $this->t(
          'Removed custom palette "@id". Click "Save configuration" to persist.',
          ['@id' => $paletteId],
        ),
      );
    }
    $form_state->setRebuild(TRUE);
  }

  /**
   * AJAX callback refreshing the Coloration settings section with announcement.
   *
   * @param array<string, mixed> $form
   *   The rebuilt form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function ajaxRefresh(array &$form, FormStateInterface $form_state): AjaxResponse {
    $response = new AjaxResponse();
    $response->addCommand(new ReplaceCommand('#' . self::WRAPPER_ID, $form['coloration_settings']));

    $status = $form_state->get('coloration_status_message');
    $errors = $form_state->get('coloration_import_errors');
    if (is_array($errors) && $errors !== []) {
      $response->addCommand(new AnnounceCommand(
        (string) $this->t('Palette JSON validation failed with @count error(s).', ['@count' => count($errors)]),
        'assertive',
      ));
    }
    elseif (is_string($status) && $status !== '') {
      $response->addCommand(new AnnounceCommand($status, 'polite'));
    }

    return $response;
  }

  /**
   * Builds the Site Defaults fieldset.
   *
   * @param array<string, mixed> $container
   *   Parent coloration_settings render array.
   * @param array<string, mixed> $settings
   *   Loaded zevarix settings array.
   * @param array<string, PaletteDefinition> $allPalettes
   *   All available palettes keyed by ID.
   * @param string $defaultPalette
   *   Active default palette ID.
   */
  private function buildSiteDefaultsSection(
    array &$container,
    array $settings,
    array $allPalettes,
    string $defaultPalette,
  ): void {
    $options = [];
    foreach ($allPalettes as $id => $palette) {
      $options[$id] = $palette->label . ' (' . $id . ')';
    }

    $container['defaults'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Site defaults & visitor switcher'),
    ];
    $container['defaults']['default_mode'] = [
      '#type' => 'select',
      '#title' => $this->t('Default appearance mode'),
      '#options' => [
        'system' => $this->t('System preference (automatic light/dark)'),
        'light' => $this->t('Light'),
        'dark' => $this->t('Dark'),
      ],
      '#default_value' => PaletteRepository::normalizeMode($settings['default_mode'] ?? 'system'),
      '#required' => TRUE,
    ];
    $container['defaults']['allow_visitor_mode_switch'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Allow visitors to switch light/dark/system mode'),
      '#default_value' => (bool) ($settings['allow_visitor_mode_switch'] ?? TRUE),
    ];
    $container['defaults']['default_palette'] = [
      '#type' => 'select',
      '#title' => $this->t('Default palette'),
      '#description' => $this->t('Applied on first paint before any visitor preference is saved.'),
      '#options' => $options,
      '#default_value' => $defaultPalette,
      '#required' => TRUE,
    ];
    $container['defaults']['allow_visitor_palette_switch'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Allow visitors to switch between enabled palettes'),
      '#description' => $this->t('When disabled, only the single default palette CSS is emitted to visitors.'),
      '#default_value' => (bool) ($settings['allow_visitor_palette_switch'] ?? TRUE),
    ];
  }

  /**
   * Builds the sortable Available Palettes table with contrast & export UI.
   *
   * @param array<string, mixed> $container
   *   Parent coloration_settings render array.
   * @param array<string, PaletteDefinition> $allPalettes
   *   All discovered palettes.
   * @param array<string, PaletteDefinition> $bundledPalettes
   *   Bundled palettes from theme inheritance chain.
   * @param array<string, mixed> $customConfig
   *   Draft imported custom palettes.
   * @param list<string> $enabledIds
   *   Ordered enabled palette IDs.
   */
  private function buildPalettesTableSection(
    array &$container,
    array $allPalettes,
    array $bundledPalettes,
    array $customConfig,
    array $enabledIds,
  ): void {
    $orderedIds = [];
    foreach ($enabledIds as $id) {
      if (isset($allPalettes[$id])) {
        $orderedIds[] = $id;
      }
    }
    foreach (array_keys($allPalettes) as $id) {
      if (!in_array($id, $orderedIds, TRUE)) {
        $orderedIds[] = $id;
      }
    }

    $container['palettes'] = [
      '#type' => 'table',
      '#caption' => $this->t('Available palettes'),
      '#header' => [
        $this->t('Enable'),
        $this->t('Palette'),
        $this->t('Swatches (Light / Dark / Pop)'),
        $this->t('WCAG 2.2 contrast'),
        $this->t('Export / Actions'),
        $this->t('Weight'),
      ],
      '#tabledrag' => [
        [
          'action' => 'order',
          'relationship' => 'sibling',
          'group' => 'coloration-palette-weight',
        ],
      ],
      '#empty' => $this->t('No palettes discovered.'),
    ];

    $weight = 0;
    foreach ($orderedIds as $id) {
      $palette = $allPalettes[$id];
      $isCustom = isset($customConfig[$id]);
      $isBundledOverride = $isCustom && isset($bundledPalettes[$id]);
      $originLabel = match (TRUE) {
        $isBundledOverride => $this->t('Imported (overrides bundled)'),
        $isCustom => $this->t('Imported'),
        $palette->origin === 'bundled:coloration' => $this->t('Bundled starter'),
        default => $this->t('Subtheme (@theme)', [
          '@theme' => str_replace('bundled:', '', $palette->origin),
        ]),
      };

      $summary = $this->contrastAdvisor->summarize($palette);

      $row = [
        '#attributes' => ['class' => ['draggable']],
        '#weight' => $weight,
      ];
      $row['enabled'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable @label', ['@label' => $palette->label]),
        '#title_display' => 'invisible',
        '#default_value' => in_array($id, $enabledIds, TRUE),
      ];
      $row['info'] = [
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'strong',
          'text' => ['#plain_text' => $palette->label],
        ],
        'meta' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => ['class' => ['coloration-admin-meta']],
          'text' => ['#plain_text' => sprintf('%s · %s', $id, (string) $originLabel)],
        ],
      ];
      if ($palette->inspiration !== NULL) {
        $row['info']['inspiration'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => ['class' => ['description']],
          'text' => ['#plain_text' => $palette->inspiration],
        ];
      }

      $row['swatches'] = $this->buildSwatchPreview($palette);
      $row['contrast'] = $this->buildContrastTrigger($palette, $summary);
      $row['actions'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['coloration-row-actions']],
        'preview' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $this->t('Preview'),
          '#attributes' => [
            'type' => 'button',
            'class' => ['button', 'button--small', 'coloration-action-btn'],
            'data-coloration-preview-palette' => $id,
            'aria-label' => (string) $this->t('Preview @label palette', ['@label' => $palette->label]),
          ],
        ],
        'export' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $this->t('Export JSON'),
          '#attributes' => [
            'type' => 'button',
            'class' => ['button', 'button--small', 'coloration-action-btn'],
            'data-coloration-open-export' => $id,
            'aria-haspopup' => 'dialog',
            'aria-label' => (string) $this->t('Export @label JSON', ['@label' => $palette->label]),
          ],
        ],
      ];
      if ($isCustom) {
        $row['actions']['delete'] = [
          '#type' => 'submit',
          '#name' => 'coloration_delete_' . $id,
          '#value' => $this->t('Delete'),
          '#coloration_action' => 'delete',
          '#coloration_palette_id' => $id,
          '#limit_validation_errors' => [],
          '#submit' => [static::class . ':deletePaletteSubmit'],
          '#ajax' => [
            'callback' => static::class . ':ajaxRefresh',
            'wrapper' => self::WRAPPER_ID,
          ],
          '#attributes' => ['class' => ['button--small', 'button--danger']],
        ];
      }

      $row['weight'] = [
        '#type' => 'weight',
        '#title' => $this->t('Weight for @label', ['@label' => $palette->label]),
        '#title_display' => 'invisible',
        '#default_value' => $weight,
        '#delta' => max(20, count($orderedIds)),
        '#attributes' => ['class' => ['coloration-palette-weight']],
      ];

      $container['palettes'][$id] = $row;
      $weight++;
    }
  }

  /**
   * Builds the Import Palette JSON panel (upload, paste, multi-pack picker).
   *
   * @param array<string, mixed> $container
   *   Parent coloration_settings render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Current form state.
   * @param array<string, PaletteDefinition> $allPalettes
   *   Existing palettes for collision detection.
   * @param bool $allowRemoteCatalog
   *   Whether the browser-side Zevarix Themes catalog importer is opted in.
   */
  private function buildImportSection(
    array &$container,
    FormStateInterface $form_state,
    array $allPalettes,
    bool $allowRemoteCatalog,
  ): void {
    $staged = $form_state->get('coloration_staged_import');
    $hasStaged = is_array($staged) && is_array($staged['palettes'] ?? NULL) && $staged['palettes'] !== [];

    $container['import'] = [
      '#type' => 'details',
      '#title' => $this->t('Import Zevarix Themes JSON palette'),
      '#description' => $this->t('Paste or upload any Zevarix Themes v2.0.0 single-palette Workbench export (*.themes.json) or multi-palette collection pack (themes.json). Validated offline in PHP with zero server-side external requests.'),
      '#open' => $hasStaged || !empty($form_state->get('coloration_import_errors')),
    ];
    $container['import']['allow_remote_catalog'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Zevarix Themes online catalog browser'),
      '#description' => $this->t('Optional. When checked, lets your browser fetch the live catalog from themes.zevarix.com (or GitHub) to browse and stage new palettes without a theme update. Once imported, palettes are stored locally in Drupal config for 100% offline runtime.'),
      '#default_value' => $allowRemoteCatalog,
      '#attributes' => ['data-coloration-remote-toggle' => ''],
    ];
    $container['import']['remote_catalog_bar'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['coloration-catalog-bar']],
      'browse' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $this->t('Browse Zevarix Themes catalog'),
        '#attributes' => array_filter([
          'type' => 'button',
          'class' => ['button', 'button--small', 'coloration-catalog-trigger'],
          'data-coloration-open-catalog' => '',
          'aria-haspopup' => 'dialog',
          'disabled' => $allowRemoteCatalog ? NULL : 'disabled',
        ], static fn(mixed $val): bool => $val !== NULL),
      ],
    ];
    $container['import']['json_file'] = [
      '#type' => 'file',
      '#title' => $this->t('Upload .json palette file'),
      '#description' => $this->t('Optional. Maximum 1 MiB. Processed in memory without saving to public files.'),
      '#attributes' => ['accept' => '.json,application/json'],
    ];
    $container['import']['json_text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Or paste Zevarix Themes JSON'),
      '#rows' => 6,
      '#attributes' => [
        'data-coloration-json-input' => '',
        'placeholder' => '{"version":"1.0.0","name":"custom-colorations","defaultColoration":"my-palette","defaultTheme":"light","semantic":{...},"colorations":[...]}',
      ],
    ];
    $container['import']['inspect'] = [
      '#type' => 'submit',
      '#name' => 'coloration_inspect_json',
      '#value' => $this->t('Inspect & validate JSON'),
      '#coloration_action' => 'inspect',
      '#limit_validation_errors' => [['coloration_settings', 'import']],
      '#submit' => [static::class . ':inspectImportSubmit'],
      '#ajax' => [
        'callback' => static::class . ':ajaxRefresh',
        'wrapper' => self::WRAPPER_ID,
      ],
      '#attributes' => ['data-coloration-inspect-submit' => ''],
    ];

    if ($hasStaged) {
      $options = [];
      $defaultSelected = [];
      $collisions = [];
      foreach ($staged['palettes'] as $id => $rawPalette) {
        $idStr = (string) $id;
        $label = (string) ($rawPalette['label'] ?? $idStr);
        $suffix = '';
        if (isset($allPalettes[$idStr])) {
          $collisions[] = $idStr;
          $suffix = ' [' . $this->t('ID already exists') . ']';
        }
        $options[$idStr] = $label . ' (' . $idStr . ')' . $suffix;
        $defaultSelected[$idStr] = $idStr;
      }

      $container['import']['staged'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Validated palettes ready to import'),
      ];
      if (!empty($staged['used_default_semantic'])) {
        $container['import']['staged']['semantic_note'] = [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => ['class' => ['description']],
          '#value' => $this->t('Bare coloration detected: canonical Zevarix Nature/Materials semantic status tokens were applied automatically.'),
        ];
      }
      $container['import']['staged']['selected'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('Select palettes to import'),
        '#options' => $options,
        '#default_value' => $defaultSelected,
      ];
      if ($collisions !== []) {
        $container['import']['staged']['overwrite_existing'] = [
          '#type' => 'checkbox',
          '#title' => $this->t('Overwrite existing palette(s) matching ID: @ids', [
            '@ids' => implode(', ', $collisions),
          ]),
          '#default_value' => FALSE,
        ];
      }
      $container['import']['staged']['commit'] = [
        '#type' => 'submit',
        '#name' => 'coloration_commit_import',
        '#value' => $this->t('Import selected palettes'),
        '#coloration_action' => 'commit',
        '#limit_validation_errors' => [
          [
            'coloration_settings',
            'import',
            'staged',
          ],
        ],
        '#submit' => [static::class . ':commitImportSubmit'],
        '#ajax' => [
          'callback' => static::class . ':ajaxRefresh',
          'wrapper' => self::WRAPPER_ID,
        ],
        '#attributes' => ['class' => ['button--primary']],
      ];
      $container['import']['staged']['cancel'] = [
        '#type' => 'submit',
        '#name' => 'coloration_cancel_import',
        '#value' => $this->t('Cancel'),
        '#coloration_action' => 'cancel',
        '#limit_validation_errors' => [],
        '#submit' => [static::class . ':cancelImportSubmit'],
        '#ajax' => [
          'callback' => static::class . ':ajaxRefresh',
          'wrapper' => self::WRAPPER_ID,
        ],
      ];
    }
  }

  /**
   * Builds mini validated-hex color swatches for Light, Dark, and Pop tokens.
   *
   * @return array<string, mixed>
   *   Render array of color chips.
   */
  private function buildSwatchPreview(PaletteDefinition $palette): array {
    $groups = [
      'light' => [
        $palette->light['ground'],
        $palette->light['card'],
        $palette->light['ink'],
        $palette->light['sidebar'],
        $palette->light['detail'],
      ],
      'dark' => [
        $palette->dark['ground'],
        $palette->dark['card'],
        $palette->dark['ink'],
        $palette->dark['sidebar'],
        $palette->dark['detail'],
      ],
      'pop' => array_map(
        static fn(array $swatch): string => $swatch['hex'],
        array_slice($palette->pop, 0, 6),
      ),
    ];

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['coloration-swatch-groups']],
    ];
    foreach ($groups as $groupName => $hexList) {
      $row = [
        '#type' => 'container',
        '#attributes' => ['class' => ['coloration-swatch-row']],
      ];
      foreach ($hexList as $idx => $hex) {
        if (!$this->validator->isValidHex($hex)) {
          continue;
        }
        $row['chip_' . $idx] = [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#attributes' => [
            'class' => ['coloration-swatch-chip'],
            'style' => 'background-color:' . $hex . ';',
            'title' => sprintf('%s: %s', $groupName, $hex),
            'aria-hidden' => 'true',
          ],
        ];
      }
      $build[$groupName] = $row;
    }

    return $build;
  }

  /**
   * Builds a compact modal trigger button for the WCAG 2.2 contrast audit.
   *
   * @param \Drupal\coloration\Palette\PaletteDefinition $palette
   *   Evaluated palette.
   * @param array<string, mixed> $summary
   *   Output of ContrastAdvisor::summarize().
   *
   * @return array<string, mixed>
   *   Render array for the contrast column.
   */
  private function buildContrastTrigger(PaletteDefinition $palette, array $summary): array {
    $hasAdvisories = $summary['advisories'] > 0;
    $badgeText = !$hasAdvisories
      ? $this->t('@passed/@total AA', [
        '@passed' => $summary['passed_aa'],
        '@total' => $summary['total'],
      ])
      : $this->t('@passed/@total AA (@adv advisory)', [
        '@passed' => $summary['passed_aa'],
        '@total' => $summary['total'],
        '@adv' => $summary['advisories'],
      ]);

    $classes = ['button', 'button--small', 'coloration-contrast-trigger'];
    $classes[] = $hasAdvisories ? 'coloration-contrast-trigger--warn' : 'coloration-contrast-trigger--pass';

    return [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => $badgeText,
      '#attributes' => [
        'type' => 'button',
        'class' => $classes,
        'data-coloration-open-contrast' => $palette->id,
        'aria-haspopup' => 'dialog',
        'aria-label' => (string) $this->t('Inspect WCAG 2.2 contrast details for @label (@summary)', [
          '@label' => $palette->label,
          '@summary' => (string) $badgeText,
        ]),
      ],
    ];
  }

  /**
   * Hydrates PaletteDefinition instances for any currently staged import items.
   *
   * @param mixed $staged
   *   Staged import structure from form state.
   *
   * @return array<string, PaletteDefinition>
   *   Map of staged palette ID => definition.
   */
  private function hydrateStagedPalettes(mixed $staged): array {
    if (!is_array($staged) || !is_array($staged['palettes'] ?? NULL)) {
      return [];
    }
    $result = [];
    foreach ($staged['palettes'] as $id => $raw) {
      if (!is_array($raw)) {
        continue;
      }
      $definition = PaletteDefinition::fromConfigArray((string) $id, $raw, 'staged');
      if ($definition !== NULL) {
        $result[$definition->id] = $definition;
      }
    }
    return $result;
  }

  /**
   * Serializes read-only palette metadata for admin modals and live preview.
   *
   * @param array<string, PaletteDefinition> $allPalettes
   *   Discovered bundled and imported palettes.
   * @param array<string, PaletteDefinition> $stagedPalettes
   *   Staged unsaved palettes from the importer.
   * @param string $defaultPalette
   *   Current default palette ID.
   * @param string $defaultMode
   *   Current default mode ('system', 'light', or 'dark').
   * @param bool $allowRemoteCatalog
   *   Whether the browser-side Zevarix Themes catalog importer is opted in.
   *
   * @return array<string, mixed>
   *   Payload attached under drupalSettings.colorationAdmin.
   */
  private function buildAdminPayload(
    array $allPalettes,
    array $stagedPalettes,
    string $defaultPalette,
    string $defaultMode,
    bool $allowRemoteCatalog,
  ): array {
    $palettesData = [];
    $combined = $allPalettes + $stagedPalettes;
    foreach ($combined as $id => $palette) {
      $summary = $this->contrastAdvisor->summarize($palette);
      $palettesData[$id] = [
        'id' => $palette->id,
        'label' => $palette->label,
        'inspiration' => $palette->inspiration ?? '',
        'staged' => isset($stagedPalettes[$id]) && !isset($allPalettes[$id]),
        'light' => $palette->light,
        'dark' => $palette->dark,
        'semantic' => $palette->semantic,
        'pop' => $palette->pop,
        'contrast' => $summary,
        'exportJson' => $this->exporter->exportSinglePaletteJson($palette),
      ];
    }

    return [
      'palettes' => $palettesData,
      'defaultPalette' => $defaultPalette,
      'defaultMode' => $defaultMode === 'dark' ? 'dark' : 'light',
      'allowRemoteCatalog' => $allowRemoteCatalog,
      'catalogUrls' => [
        'https://themes.zevarix.com/catalog.json',
        'https://raw.githubusercontent.com/zevarix/themes/main/catalog.json',
      ],
      'rawBaseUrl' => 'https://raw.githubusercontent.com/zevarix/themes/main/',
    ];
  }

  /**
   * Builds the isolated "one of everything" live palette specimen preview.
   *
   * @param array<string, mixed> $container
   *   Parent coloration_settings render array.
   * @param array<string, PaletteDefinition> $allPalettes
   *   All discovered palettes.
   * @param array<string, PaletteDefinition> $stagedPalettes
   *   Any newly staged unsaved palettes.
   * @param string $defaultPalette
   *   Default palette ID.
   * @param string $defaultMode
   *   Default appearance mode.
   */
  private function buildLivePreviewSection(
    array &$container,
    array $allPalettes,
    array $stagedPalettes,
    string $defaultPalette,
    string $defaultMode,
  ): void {
    $combined = $allPalettes + $stagedPalettes;
    if ($combined === []) {
      return;
    }

    $options = [];
    foreach ($combined as $id => $palette) {
      $suffix = isset($stagedPalettes[$id]) && !isset($allPalettes[$id])
        ? ' [' . $this->t('staged') . ']'
        : '';
      $options[$id] = $palette->label . $suffix;
    }
    $initialMode = $defaultMode === 'dark' ? 'dark' : 'light';

    $container['preview'] = [
      '#type' => 'details',
      '#title' => $this->t('Live palette preview'),
      '#description' => $this->t('Preview one of every interface surface, control, card, table, code block, pop swatch, and semantic alert using any enabled or staged palette before saving.'),
      '#open' => TRUE,
      '#attributes' => [
        'class' => ['coloration-preview-details'],
        'data-coloration-preview-section' => '',
      ],
    ];

    $container['preview']['toolbar'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['coloration-preview-toolbar']],
      'palette_wrap' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['coloration-preview-control']],
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'label',
          '#value' => $this->t('Preview palette'),
          '#attributes' => ['for' => 'coloration-preview-palette-select'],
        ],
        'select' => [
          '#type' => 'select',
          '#options' => $options,
          '#default_value' => isset($options[$defaultPalette]) ? $defaultPalette : (string) array_key_first($options),
          '#attributes' => [
            'id' => 'coloration-preview-palette-select',
            'data-coloration-preview-select' => '',
          ],
        ],
      ],
      'mode_group' => [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['coloration-preview-modes'],
          'role' => 'group',
          'aria-label' => (string) $this->t('Preview color mode'),
        ],
        'light' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $this->t('Light'),
          '#attributes' => [
            'type' => 'button',
            'class' => ['button', 'button--small', 'coloration-preview-mode-btn'],
            'data-coloration-preview-mode' => 'light',
            'aria-pressed' => $initialMode === 'light' ? 'true' : 'false',
          ],
        ],
        'dark' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $this->t('Dark'),
          '#attributes' => [
            'type' => 'button',
            'class' => ['button', 'button--small', 'coloration-preview-mode-btn'],
            'data-coloration-preview-mode' => 'dark',
            'aria-pressed' => $initialMode === 'dark' ? 'true' : 'false',
          ],
        ],
      ],
      'actions' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['coloration-preview-actions']],
        'contrast' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $this->t('Inspect WCAG contrast'),
          '#attributes' => [
            'type' => 'button',
            'class' => ['button', 'button--small'],
            'data-coloration-preview-contrast' => '',
            'aria-haspopup' => 'dialog',
          ],
        ],
        'export' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $this->t('Export JSON'),
          '#attributes' => [
            'type' => 'button',
            'class' => ['button', 'button--small'],
            'data-coloration-preview-export' => '',
            'aria-haspopup' => 'dialog',
          ],
        ],
      ],
    ];

    // Isolated specimen host populated cleanly by js/admin.js using DOM APIs.
    $container['preview']['specimen'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['coloration-specimen-host'],
        'data-coloration-specimen' => '',
        'aria-live' => 'polite',
      ],
    ];
  }

  /**
   * Resolves the target theme name, returning NULL on global theme settings.
   *
   * @param array<string, mixed> $form
   *   The theme settings form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  private function resolveTargetTheme(array $form, FormStateInterface $form_state): ?string {
    $configKey = $form['config_key']['#value'] ?? NULL;
    if ($configKey === 'system.theme.global') {
      return NULL;
    }

    $args = $form_state->getBuildInfo()['args'] ?? [];
    $theme = is_string($args[0] ?? NULL) ? trim($args[0]) : '';
    if ($theme === '') {
      return NULL;
    }

    if (!$this->themeExtensionList->exists($theme)) {
      return NULL;
    }

    return $theme;
  }

  /**
   * Resolves ordered theme filesystem paths along the target inheritance chain.
   *
   * @return array<string, string>
   *   Map of theme machine name => filesystem directory path.
   */
  private function resolveThemePathChain(string $targetTheme): array {
    $chain = [];
    $current = $targetTheme;
    $visited = [];

    while ($current !== '' && !isset($visited[$current]) && $this->themeExtensionList->exists($current)) {
      $visited[$current] = TRUE;
      $extension = $this->themeExtensionList->get($current);
      $path = $extension->getPath();
      if (!is_dir($path) && defined('DRUPAL_ROOT')) {
        $candidate = DRUPAL_ROOT . '/' . ltrim($path, '/');
        if (is_dir($candidate)) {
          $path = $candidate;
        }
      }
      $chain[$current] = $path;
      $base = $extension->info['base theme'] ?? FALSE;
      $current = is_string($base) ? $base : '';
    }

    return array_reverse($chain, TRUE);
  }

  /**
   * Loads zevarix settings for the target theme with coloration fallback.
   *
   * @return array<string, mixed>
   *   Theme zevarix settings array.
   */
  private function loadThemeSettings(string $targetTheme): array {
    $settings = $this->configFactory->get($targetTheme . '.settings')->get('zevarix');
    if (is_array($settings)) {
      return $settings;
    }
    $fallback = $this->configFactory->get('coloration.settings')->get('zevarix');
    return is_array($fallback) ? $fallback : [];
  }

  /**
   * Reads pasted JSON or an unmanaged uploaded .json file in memory.
   *
   * @return array{json: ?string, error: ?string}
   *   Extracted JSON payload or explicit upload error message.
   */
  private function extractRawImportJson(FormStateInterface $form_state): array {
    $request = $this->requestStack->getCurrentRequest();
    if ($request !== NULL) {
      $filesBag = $request->files->all();
      $uploaded = $this->findUploadedJsonFile($filesBag);
      if ($uploaded instanceof UploadedFile) {
        if (!$uploaded->isValid()) {
          return [
            'json' => NULL,
            'error' => $uploaded->getErrorMessage(),
          ];
        }
        $size = $uploaded->getSize();
        if (is_int($size) && $size > PaletteConstants::MAX_IMPORT_BYTES) {
          return [
            'json' => NULL,
            'error' => (string) $this->t(
              'Uploaded file exceeds the @max byte limit.',
              ['@max' => PaletteConstants::MAX_IMPORT_BYTES],
            ),
          ];
        }
        $contents = file_get_contents(
          $uploaded->getPathname(),
          FALSE,
          NULL,
          0,
          PaletteConstants::MAX_IMPORT_BYTES + 1,
        );
        if (!is_string($contents)) {
          return [
            'json' => NULL,
            'error' => (string) $this->t('Could not read the uploaded JSON file.'),
          ];
        }
        if (strlen($contents) > PaletteConstants::MAX_IMPORT_BYTES) {
          return [
            'json' => NULL,
            'error' => (string) $this->t(
              'Uploaded file exceeds the @max byte limit.',
              ['@max' => PaletteConstants::MAX_IMPORT_BYTES],
            ),
          ];
        }
        if (trim($contents) !== '') {
          return ['json' => $contents, 'error' => NULL];
        }
      }
    }

    $pasted = $form_state->getValue([
      'coloration_settings',
      'import',
      'json_text',
    ]);
    if (is_string($pasted) && trim($pasted) !== '') {
      return ['json' => $pasted, 'error' => NULL];
    }

    return ['json' => NULL, 'error' => NULL];
  }

  /**
   * Recursively locates our unmanaged UploadedFile inside Symfony's files bag.
   *
   * @param array<mixed> $filesBag
   *   Nested files array from Symfony Request::files.
   */
  private function findUploadedJsonFile(array $filesBag): ?UploadedFile {
    foreach ($filesBag as $key => $value) {
      if ($value instanceof UploadedFile && str_contains((string) $key, 'json_file')) {
        return $value;
      }
      if (is_array($value)) {
        $found = $this->findUploadedJsonFile($value);
        if ($found !== NULL) {
          return $found;
        }
      }
    }
    return NULL;
  }

  /**
   * Extracts enabled palette IDs sorted by admin tabledrag weight.
   *
   * @param array<string, mixed> $rows
   *   Submitted palette table rows.
   *
   * @return list<string>
   *   Ordered enabled palette IDs.
   */
  private function extractOrderedEnabledIds(array $rows): array {
    $enabled = [];
    foreach ($rows as $id => $row) {
      if (!is_array($row) || empty($row['enabled'])) {
        continue;
      }
      $idStr = (string) $id;
      if (!$this->validator->isValidId($idStr)) {
        continue;
      }
      $enabled[] = [
        'id' => $idStr,
        'weight' => (int) ($row['weight'] ?? 0),
      ];
    }

    usort($enabled, static fn(array $a, array $b): int => $a['weight'] <=> $b['weight']);

    return array_map(
      static fn(array $entry): string => $entry['id'],
      $enabled,
    );
  }

}
