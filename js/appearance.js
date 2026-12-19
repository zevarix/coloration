((Drupal, once) => {
  'use strict';

  const MODES = ['system', 'light', 'dark'];
  const root = document.documentElement;
  let mediaQuery = null;
  let mediaListener = null;

  /**
   * Reads a localStorage item safely when storage is blocked or unavailable.
   *
   * @param {string} key
   *   Storage key name.
   *
   * @return {string|null}
   *   Stored value or null.
   */
  function readStorage(key) {
    try {
      return window.localStorage.getItem(key);
    } catch {
      return null;
    }
  }

  /**
   * Writes a localStorage item safely without throwing in private contexts.
   *
   * @param {string} key
   *   Storage key name.
   * @param {string} value
   *   Value to store.
   */
  function writeStorage(key, value) {
    try {
      window.localStorage.setItem(key, value);
    } catch {
      // Ignore storage quota or privacy-mode exceptions.
    }
  }

  /**
   * Returns the storage key prefix for the active Drupal theme.
   *
   * @return {string}
   *   Prefix string.
   */
  function storagePrefix() {
    return root.dataset.storagePrefix || 'coloration';
  }

  /**
   * Returns the allowlist of enabled visitor palette IDs.
   *
   * @return {string[]}
   *   Allowed palette IDs.
   */
  function allowedPalettes() {
    const raw = root.dataset.colorationChoices || '';
    return raw ? raw.split(' ').filter(Boolean) : [];
  }

  /**
   * Resolves a mode preference ('system', 'light', 'dark') to 'light' or 'dark'.
   *
   * @param {string} preference
   *   Requested mode preference.
   *
   * @return {string}
   *   Effective 'light' or 'dark' theme value.
   */
  function resolveTheme(preference) {
    if (preference === 'light' || preference === 'dark') {
      return preference;
    }
    const prefersDark =
      window.matchMedia &&
      window.matchMedia('(prefers-color-scheme: dark)').matches;
    return prefersDark ? 'dark' : 'light';
  }

  /**
   * Synchronizes all switcher controls in the document with active state.
   */
  function syncControls() {
    const preference = root.dataset.themePreference || 'system';
    const resolvedTheme = root.dataset.theme || resolveTheme(preference);
    const activePalette = root.dataset.coloration || '';

    document.querySelectorAll('[data-zevarix-mode]').forEach((button) => {
      const targetMode = button.getAttribute('data-zevarix-mode');
      button.setAttribute(
        'aria-pressed',
        targetMode === preference ? 'true' : 'false',
      );
    });

    document.querySelectorAll('[data-zevarix-mode-toggle]').forEach((button) => {
      button.setAttribute(
        'aria-pressed',
        resolvedTheme === 'dark' ? 'true' : 'false',
      );
      const label = button.querySelector('[data-zevarix-mode-label]');
      if (label) {
        label.textContent =
          preference === 'system'
            ? Drupal.t('System (@mode)', { '@mode': resolvedTheme })
            : Drupal.t('@mode', { '@mode': resolvedTheme });
      }
    });

    document
      .querySelectorAll('[data-zevarix-palette-select]')
      .forEach((select) => {
        if (select.value !== activePalette) {
          select.value = activePalette;
        }
      });

    document
      .querySelectorAll('[data-zevarix-palette-option]')
      .forEach((button) => {
        const id = button.getAttribute('data-zevarix-palette-option');
        button.setAttribute(
          'aria-pressed',
          id === activePalette ? 'true' : 'false',
        );
      });
  }

  /**
   * Applies a mode preference ('system', 'light', or 'dark') and persists it.
   *
   * @param {string} preference
   *   Target preference.
   * @param {boolean} announce
   *   Whether to announce the change to assistive technology.
   */
  function applyMode(preference, announce = false) {
    const normalized = MODES.includes(preference) ? preference : 'system';
    const resolved = resolveTheme(normalized);
    root.dataset.themePreference = normalized;
    root.dataset.theme = resolved;
    writeStorage(`${storagePrefix()}:mode`, normalized);
    syncControls();

    if (announce && typeof Drupal.announce === 'function') {
      Drupal.announce(
        Drupal.t('Appearance mode set to @mode.', { '@mode': normalized }),
      );
    }
  }

  /**
   * Applies an allowed palette ID and persists it.
   *
   * @param {string} paletteId
   *   Target palette ID.
   * @param {string} label
   *   Human-readable label for announcement.
   * @param {boolean} announce
   *   Whether to announce the change to assistive technology.
   */
  function applyPalette(paletteId, label = '', announce = false) {
    const choices = allowedPalettes();
    if (choices.length === 0 || !choices.includes(paletteId)) {
      return;
    }
    root.dataset.coloration = paletteId;
    writeStorage(`${storagePrefix()}:coloration`, paletteId);
    syncControls();

    if (announce && typeof Drupal.announce === 'function') {
      Drupal.announce(
        Drupal.t('Color palette changed to @label.', {
          '@label': label || paletteId,
        }),
      );
    }
  }

  /**
   * Attaches and cleans up Coloration appearance switcher behavior.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.colorationAppearance = {
    attach(context) {
      // Ensure live OS color-scheme changes update when preference is 'system'.
      if (!mediaQuery && window.matchMedia) {
        mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        mediaListener = () => {
          if ((root.dataset.themePreference || 'system') === 'system') {
            root.dataset.theme = mediaQuery.matches ? 'dark' : 'light';
            syncControls();
          }
        };
        if (typeof mediaQuery.addEventListener === 'function') {
          mediaQuery.addEventListener('change', mediaListener);
        }
      }

      // Restore any persisted valid choices if bootstrap script did not run.
      const savedMode = readStorage(`${storagePrefix()}:mode`);
      if (root.dataset.themeSwitch === '1' && savedMode && MODES.includes(savedMode)) {
        root.dataset.themePreference = savedMode;
        root.dataset.theme = resolveTheme(savedMode);
      } else if (!root.dataset.theme) {
        root.dataset.theme = resolveTheme(root.dataset.themePreference || 'system');
      }

      once('coloration-mode-btn', '[data-zevarix-mode]', context).forEach(
        (button) => {
          button.addEventListener('click', () => {
            const target = button.getAttribute('data-zevarix-mode') || 'system';
            applyMode(target, true);
          });
        },
      );

      once(
        'coloration-mode-toggle',
        '[data-zevarix-mode-toggle]',
        context,
      ).forEach((button) => {
        button.addEventListener('click', () => {
          const current = root.dataset.theme || 'light';
          applyMode(current === 'dark' ? 'light' : 'dark', true);
        });
      });

      once(
        'coloration-palette-select',
        '[data-zevarix-palette-select]',
        context,
      ).forEach((select) => {
        select.addEventListener('change', () => {
          const option = select.options[select.selectedIndex];
          applyPalette(select.value, option ? option.textContent.trim() : '', true);
        });
      });

      once(
        'coloration-palette-option',
        '[data-zevarix-palette-option]',
        context,
      ).forEach((button) => {
        button.addEventListener('click', () => {
          const id = button.getAttribute('data-zevarix-palette-option') || '';
          applyPalette(id, button.textContent.trim(), true);
        });
      });

      syncControls();
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      once.remove('coloration-mode-btn', '[data-zevarix-mode]', context);
      once.remove(
        'coloration-mode-toggle',
        '[data-zevarix-mode-toggle]',
        context,
      );
      once.remove(
        'coloration-palette-select',
        '[data-zevarix-palette-select]',
        context,
      );
      once.remove(
        'coloration-palette-option',
        '[data-zevarix-palette-option]',
        context,
      );

      if (context === document && mediaQuery && mediaListener) {
        if (typeof mediaQuery.removeEventListener === 'function') {
          mediaQuery.removeEventListener('change', mediaListener);
        }
        mediaQuery = null;
        mediaListener = null;
      }
    },
  };
})(Drupal, once);
