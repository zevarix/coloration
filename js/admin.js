/**
 * @file
 * Admin UI for Coloration: contrast modal, export modal, live specimen, and
 * opt-in browser-side Zevarix Themes catalog importer.
 */
((Drupal, drupalSettings, once) => {
  'use strict';

  let sharedDialog = null;
  let lastTrigger = null;
  let cachedCatalog = null;

  /**
   * Creates an HTML element with optional classes and textContent.
   *
   * @param {string} tag
   *   Tag name.
   * @param {string|string[]} [classes]
   *   Class name(s).
   * @param {string} [text]
   *   Plain text content.
   *
   * @return {HTMLElement}
   *   Constructed DOM element.
   */
  function el(tag, classes = '', text = '') {
    const node = document.createElement(tag);
    if (Array.isArray(classes)) {
      classes.filter(Boolean).forEach((cls) => node.classList.add(cls));
    } else if (classes) {
      classes
        .split(' ')
        .filter(Boolean)
        .forEach((cls) => node.classList.add(cls));
    }
    if (text !== '') {
      node.textContent = text;
    }
    return node;
  }

  /**
   * Returns or creates the singleton top-layer <dialog> modal.
   *
   * @return {HTMLDialogElement}
   *   Modal dialog element.
   */
  function getDialog() {
    if (sharedDialog && document.body.contains(sharedDialog)) {
      return sharedDialog;
    }

    const dialog = document.createElement('dialog');
    dialog.className = 'coloration-modal';
    dialog.setAttribute('aria-labelledby', 'coloration-modal-title');

    const header = el('div', 'coloration-modal__header');
    const titleGroup = el('div', 'coloration-modal__title-group');
    const title = el('h2', 'coloration-modal__title');
    title.id = 'coloration-modal-title';
    const subtitle = el('p', 'coloration-modal__subtitle');
    titleGroup.append(title, subtitle);

    const closeBtn = el(
      'button',
      'button button--small coloration-modal__close',
      Drupal.t('Close'),
    );
    closeBtn.type = 'button';
    closeBtn.setAttribute('aria-label', Drupal.t('Close dialog'));
    closeBtn.addEventListener('click', () => dialog.close());

    header.append(titleGroup, closeBtn);
    const body = el('div', 'coloration-modal__body');
    dialog.append(header, body);

    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) {
        dialog.close();
      }
    });

    dialog.addEventListener('close', () => {
      if (lastTrigger && typeof lastTrigger.focus === 'function') {
        lastTrigger.focus();
      }
      lastTrigger = null;
    });

    document.body.appendChild(dialog);
    sharedDialog = dialog;
    return dialog;
  }

  /**
   * Opens the shared modal dialog with the given heading and content element.
   *
   * @param {string} titleText
   *   Modal title.
   * @param {string} subtitleText
   *   Modal subtitle.
   * @param {HTMLElement} contentNode
   *   Modal body node.
   * @param {HTMLElement|null} trigger
   *   Triggering element for focus return on close.
   */
  function openModal(titleText, subtitleText, contentNode, trigger) {
    const dialog = getDialog();
    lastTrigger = trigger || document.activeElement;
    dialog.querySelector('.coloration-modal__title').textContent = titleText;
    const sub = dialog.querySelector('.coloration-modal__subtitle');
    sub.textContent = subtitleText;
    sub.hidden = subtitleText === '';
    const body = dialog.querySelector('.coloration-modal__body');
    body.textContent = '';
    body.appendChild(contentNode);

    if (typeof dialog.showModal === 'function') {
      if (!dialog.open) {
        dialog.showModal();
      }
    } else {
      dialog.setAttribute('open', 'open');
    }
    const closeBtn = dialog.querySelector('.coloration-modal__close');
    if (closeBtn) {
      closeBtn.focus();
    }
  }

  /**
   * Renders the Zevarix-style WCAG 2.2 contrast audit modal for a palette.
   *
   * @param {object} palette
   *   Palette metadata from drupalSettings.colorationAdmin.
   * @param {HTMLElement|null} trigger
   *   Button that opened the modal.
   */
  function showContrastModal(palette, trigger) {
    const summary = palette.contrast;
    const grid = el('div', 'coloration-contrast-grid');

    [
      { key: 'light', label: Drupal.t('Light mode'), passed: summary.light_passed_aa },
      { key: 'dark', label: Drupal.t('Dark mode'), passed: summary.dark_passed_aa },
    ].forEach(({ key, label, passed }) => {
      const col = el('section', 'coloration-contrast-col');
      const head = el('div', 'coloration-contrast-col__head');
      head.append(
        el('h3', '', label),
        el(
          'span',
          'coloration-contrast-ratio',
          Drupal.t('@passed/@total AA', {
            '@passed': passed,
            '@total': summary.pairs_per_mode,
          }),
        ),
      );

      const list = el('ul', 'coloration-contrast-list');
      (summary.details[key] || []).forEach((item) => {
        const li = el('li', 'coloration-contrast-item');

        const sample = el('span', 'coloration-contrast-sample', 'Aa');
        sample.style.color = item.foreground_hex;
        sample.style.backgroundColor = item.background_hex;
        sample.setAttribute('aria-hidden', 'true');

        const pair = el('div', 'coloration-contrast-pair');
        pair.append(
          el('span', 'coloration-contrast-pair__label', item.label),
          el(
            'span',
            'coloration-contrast-pair__tokens',
            `${item.foreground_token} / ${item.background_token}`,
          ),
        );

        const ratio = el('span', 'coloration-contrast-ratio', item.formatted);

        let badgeClass = 'coloration-contrast-badge--fail';
        if (item.level === 'AAA') {
          badgeClass = 'coloration-contrast-badge--aaa';
        } else if (item.level === 'AA') {
          badgeClass = 'coloration-contrast-badge--aa';
        } else if (item.level === 'AA Large') {
          badgeClass = 'coloration-contrast-badge--large';
        }
        const badge = el(
          'span',
          ['coloration-contrast-badge', badgeClass],
          item.level,
        );

        li.append(sample, pair, ratio, badge);
        list.appendChild(li);
      });

      col.append(head, list);
      grid.appendChild(col);
    });

    const subtitle =
      summary.advisories === 0
        ? Drupal.t('@passed/@total canonical pairs pass WCAG 2.2 AA.', {
            '@passed': summary.passed_aa,
            '@total': summary.total,
          })
        : Drupal.t('@passed/@total pass WCAG 2.2 AA (@adv advisory).', {
            '@passed': summary.passed_aa,
            '@total': summary.total,
            '@adv': summary.advisories,
          });

    openModal(
      Drupal.t('WCAG 2.2 contrast — @label', { '@label': palette.label }),
      subtitle,
      grid,
      trigger,
    );
  }

  /**
   * Renders the Export JSON modal with Copy and Download actions.
   *
   * @param {object} palette
   *   Palette metadata from drupalSettings.colorationAdmin.
   * @param {HTMLElement|null} trigger
   *   Button that opened the modal.
   */
  function showExportModal(palette, trigger) {
    const wrap = el('div');
    const toolbar = el('div', 'coloration-export-toolbar');
    const status = el('span', 'coloration-export-status');
    status.setAttribute('role', 'status');

    const copyBtn = el(
      'button',
      'button button--small button--primary',
      Drupal.t('Copy JSON'),
    );
    copyBtn.type = 'button';
    copyBtn.addEventListener('click', () => {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(palette.exportJson).then(
          () => {
            status.textContent = Drupal.t('Copied JSON to clipboard.');
            if (typeof Drupal.announce === 'function') {
              Drupal.announce(Drupal.t('Palette JSON copied to clipboard.'));
            }
          },
          () => {
            status.textContent = Drupal.t('Copy failed; select and copy below.');
          },
        );
      } else {
        status.textContent = Drupal.t('Clipboard API unavailable; select and copy below.');
      }
    });

    const downloadBtn = el(
      'button',
      'button button--small',
      Drupal.t('Download .json'),
    );
    downloadBtn.type = 'button';
    downloadBtn.addEventListener('click', () => {
      const blob = new Blob([`${palette.exportJson}\n`], {
        type: 'application/json;charset=utf-8',
      });
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = `${palette.id}.themes.json`;
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      URL.revokeObjectURL(url);
      status.textContent = Drupal.t('Downloaded @file.', {
        '@file': `${palette.id}.themes.json`,
      });
    });

    toolbar.append(copyBtn, downloadBtn, status);

    const pre = el('pre', 'coloration-export-json');
    pre.tabIndex = 0;
    const code = el('code', '', palette.exportJson);
    pre.appendChild(code);

    wrap.append(toolbar, pre);

    openModal(
      Drupal.t('Export Zevarix Themes JSON — @label', {
        '@label': palette.label,
      }),
      Drupal.t('Compatible with zevarix/themes Workbench and any Coloration site.'),
      wrap,
      trigger,
    );
  }

  /**
   * Builds and updates the isolated "one of everything" live specimen preview.
   *
   * @param {HTMLElement} host
   *   Specimen host container.
   * @param {object} palette
   *   Selected palette data.
   * @param {string} mode
   *   'light' or 'dark'.
   */
  function renderSpecimen(host, palette, mode) {
    const resolvedMode = mode === 'dark' ? 'dark' : 'light';
    const tokens = palette[resolvedMode] || {};
    const semantic = (palette.semantic && palette.semantic[resolvedMode]) || {};

    const root = el('div', 'coloration-specimen');
    root.dataset.previewPalette = palette.id;
    root.dataset.previewMode = resolvedMode;

    Object.entries(tokens).forEach(([key, value]) => {
      root.style.setProperty(`--${key}`, value);
    });
    Object.entries(semantic).forEach(([key, value]) => {
      root.style.setProperty(`--${key}`, value);
    });
    if (tokens.ink) {
      root.style.setProperty('--accent', tokens.ink);
    }
    if (tokens['ink-hover']) {
      root.style.setProperty('--accent-hover', tokens['ink-hover']);
    }
    (palette.pop || []).forEach((swatch, idx) => {
      root.style.setProperty(`--pop-${idx + 1}`, swatch.hex);
    });

    // Left Workbench sidebar rail.
    const rail = el('aside', 'coloration-specimen__rail');
    rail.setAttribute('aria-label', Drupal.t('Preview navigation rail'));
    const brand = el('div', 'coloration-specimen__brand');
    brand.append(
      el('span', 'coloration-specimen__mark', 'CL'),
      el('span', 'coloration-specimen__brand-title', palette.label),
    );
    const navWrap = el('div');
    navWrap.appendChild(
      el('p', 'coloration-specimen__rail-label', Drupal.t('Navigation')),
    );
    const navList = el('ul', 'coloration-specimen__nav');
    [
      { label: Drupal.t('Overview'), active: true },
      { label: Drupal.t('Articles'), active: false },
      { label: Drupal.t('Tutorials'), active: false },
      { label: Drupal.t('Contact'), active: false },
    ].forEach((item) => {
      navList.appendChild(
        el(
          'li',
          item.active
            ? 'coloration-specimen__nav-item coloration-specimen__nav-item--active'
            : 'coloration-specimen__nav-item',
          item.label,
        ),
      );
    });
    navWrap.appendChild(navList);

    const railMeta = el(
      'div',
      'coloration-specimen__rail-meta',
      `${palette.id} · ${resolvedMode}`,
    );
    rail.append(brand, navWrap, railMeta);

    // Main workspace column.
    const main = el('div', 'coloration-specimen__main');
    const crumb = el('div', 'coloration-specimen__crumb');
    crumb.append(
      el('span', '', 'Home / Theme Preview / Specimen'),
      el(
        'span',
        '',
        Drupal.t('@passed/@total AA', {
          '@passed': palette.contrast.passed_aa,
          '@total': palette.contrast.total,
        }),
      ),
    );

    const body = el('div', 'coloration-specimen__body');
    const grid = el('div', 'coloration-specimen__grid');

    // Card 1: Typography, links, code, buttons.
    const typoCard = el('section', 'coloration-specimen__card');
    typoCard.appendChild(el('h4', '', Drupal.t('Typography, Surfaces & Actions')));
    const para = el('p');
    para.append(
      document.createTextNode(`${Drupal.t('Secondary body copy with an')} `),
      el('span', 'coloration-specimen__link', Drupal.t('inline link')),
      document.createTextNode(` ${Drupal.t('and')} `),
      el('code', 'coloration-specimen__code', 'data-coloration'),
      document.createTextNode('.'),
    );
    typoCard.appendChild(para);
    typoCard.appendChild(
      el(
        'div',
        'coloration-specimen__muted',
        palette.inspiration || Drupal.t('Muted metadata (--ink-3) on --card'),
      ),
    );
    typoCard.appendChild(
      el(
        'pre',
        'coloration-specimen__pre',
        `html[data-coloration="${palette.id}"][data-theme="${resolvedMode}"]`,
      ),
    );
    const btnBar = el('div', 'coloration-specimen__actions');
    const primaryBtn = el(
      'button',
      'coloration-specimen__btn coloration-specimen__btn--primary',
      Drupal.t('Primary action'),
    );
    primaryBtn.type = 'button';
    const secondaryBtn = el(
      'button',
      'coloration-specimen__btn',
      Drupal.t('Secondary'),
    );
    secondaryBtn.type = 'button';
    btnBar.append(primaryBtn, secondaryBtn);
    typoCard.appendChild(btnBar);

    // Card 2: Form controls, switches, track, table, pop swatches.
    const controlCard = el('section', 'coloration-specimen__card');
    controlCard.appendChild(el('h4', '', Drupal.t('Controls, Table & Pop Swatches')));
    const formRow = el('div', 'coloration-specimen__form-row');

    const okField = el('div', 'coloration-specimen__field');
    okField.appendChild(
      el('span', 'coloration-specimen__field-label', Drupal.t('Text field')),
    );
    const okInput = el('input', 'coloration-specimen__input');
    okInput.type = 'text';
    okInput.value = palette.label;
    okInput.readOnly = true;
    okInput.setAttribute('aria-label', Drupal.t('Sample text field'));
    okField.appendChild(okInput);

    const errField = el('div', 'coloration-specimen__field');
    errField.appendChild(
      el('span', 'coloration-specimen__field-label', Drupal.t('Error state')),
    );
    const errInput = el(
      'input',
      'coloration-specimen__input coloration-specimen__input--error',
    );
    errInput.type = 'text';
    errInput.value = Drupal.t('Validation example');
    errInput.readOnly = true;
    errInput.setAttribute('aria-label', Drupal.t('Sample error field'));
    errField.appendChild(errInput);

    formRow.append(okField, errField);
    controlCard.appendChild(formRow);

    const switches = el('div', 'coloration-specimen__switches');
    const swOff = el('span', 'coloration-specimen__switch-pill');
    swOff.appendChild(el('span', 'coloration-specimen__switch-thumb'));
    const swOn = el(
      'span',
      'coloration-specimen__switch-pill coloration-specimen__switch-pill--on',
    );
    swOn.appendChild(el('span', 'coloration-specimen__switch-thumb'));
    switches.append(
      swOff,
      el('span', '', Drupal.t('Off')),
      swOn,
      el('span', '', Drupal.t('Active')),
    );
    controlCard.appendChild(switches);

    const track = el('div', 'coloration-specimen__track');
    track.appendChild(el('div', 'coloration-specimen__track-fill'));
    controlCard.appendChild(track);

    const table = el('table', 'coloration-specimen__table');
    const thead = el('thead');
    const headTr = el('tr');
    headTr.append(
      el('th', '', Drupal.t('Token')),
      el('th', '', Drupal.t('Hex')),
      el('th', '', Drupal.t('Role')),
    );
    thead.appendChild(headTr);
    const tbody = el('tbody');
    [
      ['--ground', tokens.ground || '', Drupal.t('Page canvas')],
      ['--ink', tokens.ink || '', Drupal.t('Primary ink')],
      ['--detail', tokens.detail || '', Drupal.t('Active rule')],
    ].forEach(([tok, hex, role]) => {
      const tr = el('tr');
      tr.append(el('td', '', tok), el('td', '', hex), el('td', '', role));
      tbody.appendChild(tr);
    });
    table.append(thead, tbody);
    controlCard.appendChild(table);

    const pops = el('div', 'coloration-specimen__pops');
    (palette.pop || []).slice(0, 6).forEach((swatch) => {
      const chip = el('span', 'coloration-specimen__pop-chip');
      const dot = el('span', 'coloration-specimen__pop-dot');
      dot.style.backgroundColor = swatch.hex;
      chip.append(dot, document.createTextNode(swatch.label));
      pops.appendChild(chip);
    });
    controlCard.appendChild(pops);

    grid.append(typoCard, controlCard);

    // Semantic status alerts strip.
    const alerts = el('div', 'coloration-specimen__alerts');
    [
      ['coloration-specimen__alert--status', Drupal.t('Status: Saved')],
      ['coloration-specimen__alert--warning', Drupal.t('Warning: Review')],
      ['coloration-specimen__alert--error', Drupal.t('Error: Required')],
      ['coloration-specimen__alert--info', Drupal.t('Info: Offline')],
    ].forEach(([cls, text]) => {
      alerts.appendChild(el('div', ['coloration-specimen__alert', cls], text));
    });

    body.append(grid, alerts);
    main.append(crumb, body);
    root.append(rail, main);

    host.textContent = '';
    host.appendChild(root);
  }

  /**
   * Fetches JSON trying primary then fallback URLs cleanly in the browser.
   *
   * @param {string[]} urls
   *   Candidate HTTPS URLs.
   *
   * @return {Promise<object>}
   *   Parsed JSON payload.
   */
  async function fetchJsonWithFallback(urls) {
    let lastError = null;
    for (let i = 0; i < urls.length; i += 1) {
      try {
        const response = await fetch(urls[i], {
          mode: 'cors',
          credentials: 'omit',
          headers: { Accept: 'application/json' },
        });
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }
        return await response.json();
      } catch (error) {
        lastError = error;
      }
    }
    throw lastError || new Error('Unable to load remote JSON.');
  }

  /**
   * Flattens catalog.json collection tree into searchable palette entries.
   *
   * @param {object} catalog
   *   Parsed catalog.json object.
   *
   * @return {Array<object>}
   *   Flat list of palette catalog items.
   */
  function flattenCatalog(catalog) {
    const items = [];
    const walk = (nodes, topCategory) => {
      (nodes || []).forEach((node) => {
        const category = topCategory || node.name || '';
        if (Array.isArray(node.palettes) && node.assets && node.assets.json) {
          node.palettes.forEach((p) => {
            items.push({
              id: p.id,
              name: p.name || p.id,
              description: p.description || node.description || '',
              category,
              packName: node.name || node.id || '',
              packPath: node.path || '',
              packJsonUrl: node.assets.json,
              tags: Array.isArray(p.tags) ? p.tags : [],
            });
          });
        }
        if (Array.isArray(node.children)) {
          walk(node.children, category);
        }
      });
    };
    walk(catalog.collections || [], '');
    return items;
  }

  /**
   * Loads a single palette or full pack into Drupal's server-side JSON importer.
   *
   * @param {object} item
   *   Flattened catalog item.
   * @param {boolean} wholePack
   *   TRUE to import the entire pack; FALSE for just item.id.
   * @param {object} config
   *   drupalSettings.colorationAdmin configuration.
   * @param {HTMLElement} statusNode
   *   Live status message node inside the modal.
   */
  async function stageFromCatalog(item, wholePack, config, statusNode) {
    statusNode.textContent = Drupal.t('Fetching @name…', {
      '@name': wholePack ? item.packName : item.name,
    });
    const urls = [item.packJsonUrl];
    if (config.rawBaseUrl && item.packPath) {
      urls.push(`${config.rawBaseUrl}${item.packPath}/themes.json`);
    }

    try {
      const packData = await fetchJsonWithFallback(urls);
      let payload = packData;
      if (!wholePack && Array.isArray(packData.colorations)) {
        const match = packData.colorations.filter((c) => c && c.id === item.id);
        if (match.length > 0) {
          payload = {
            ...packData,
            defaultColoration: item.id,
            colorations: match,
          };
        }
      }

      const textarea = document.querySelector('[data-coloration-json-input]');
      const inspectBtn = document.querySelector('[data-coloration-inspect-submit]');
      if (!textarea || !inspectBtn) {
        statusNode.textContent = Drupal.t('Import form controls were not found.');
        return;
      }

      textarea.value = JSON.stringify(payload, null, 2);
      const importDetails = textarea.closest('details');
      if (importDetails) {
        importDetails.open = true;
      }

      const dialog = getDialog();
      dialog.close();

      if (typeof Drupal.announce === 'function') {
        Drupal.announce(
          Drupal.t('Loaded @name into importer. Validating…', {
            '@name': wholePack ? item.packName : item.name,
          }),
        );
      }
      inspectBtn.click();
    } catch (error) {
      statusNode.textContent = Drupal.t('Failed to fetch palette JSON: @err', {
        '@err': error.message || String(error),
      });
    }
  }

  /**
   * Opens the opt-in Zevarix Themes browser-side catalog importer modal.
   *
   * @param {object} config
   *   drupalSettings.colorationAdmin configuration.
   * @param {HTMLElement|null} trigger
   *   Triggering button element.
   */
  async function showCatalogModal(config, trigger) {
    const wrap = el('div');
    const controls = el('div', 'coloration-catalog-controls');

    const searchWrap = el('div', 'coloration-preview-control coloration-catalog-search');
    const searchLabel = el('label', '', Drupal.t('Search palettes or packs'));
    searchLabel.htmlFor = 'coloration-catalog-search-input';
    const searchInput = el('input', 'form-text');
    searchInput.type = 'search';
    searchInput.id = 'coloration-catalog-search-input';
    searchInput.placeholder = Drupal.t('e.g. paper, slate, copper, nintendo…');
    searchWrap.append(searchLabel, searchInput);

    const catWrap = el('div', 'coloration-preview-control');
    const catLabel = el('label', '', Drupal.t('Category'));
    catLabel.htmlFor = 'coloration-catalog-category-select';
    const catSelect = el('select', 'form-select');
    catSelect.id = 'coloration-catalog-category-select';
    const allOpt = el('option', '', Drupal.t('All categories'));
    allOpt.value = '';
    catSelect.appendChild(allOpt);
    catWrap.append(catLabel, catSelect);

    controls.append(searchWrap, catWrap);

    const status = el(
      'p',
      'coloration-catalog-status',
      Drupal.t('Loading live catalog from themes.zevarix.com…'),
    );
    status.setAttribute('role', 'status');
    const grid = el('div', 'coloration-catalog-grid');
    wrap.append(controls, status, grid);

    openModal(
      Drupal.t('Browse Zevarix Themes catalog'),
      Drupal.t('Fetches live packs in your browser; Drupal validates and saves imported palettes locally.'),
      wrap,
      trigger,
    );

    const renderList = (allItems) => {
      const q = searchInput.value.trim().toLowerCase();
      const cat = catSelect.value;
      const filtered = allItems.filter((item) => {
        if (cat && item.category !== cat) {
          return false;
        }
        if (!q) {
          return true;
        }
        const hay = `${item.name} ${item.id} ${item.packName} ${item.category} ${item.description} ${item.tags.join(' ')}`.toLowerCase();
        return hay.includes(q);
      });

      status.textContent = Drupal.t('Showing @shown of @total palettes.', {
        '@shown': filtered.length,
        '@total': allItems.length,
      });
      grid.textContent = '';

      filtered.slice(0, 60).forEach((item) => {
        const card = el('article', 'coloration-catalog-card');
        const head = el('div', 'coloration-catalog-card__head');
        head.append(
          el('h3', 'coloration-catalog-card__title', item.name),
          el('span', 'coloration-catalog-card__pack', `${item.category} / ${item.packName}`),
        );
        card.appendChild(head);
        if (item.description) {
          card.appendChild(
            el('p', 'coloration-catalog-card__desc', item.description),
          );
        }

        const actions = el('div', 'coloration-catalog-card__actions');
        const oneBtn = el(
          'button',
          'button button--small button--primary',
          Drupal.t('Import palette'),
        );
        oneBtn.type = 'button';
        oneBtn.addEventListener('click', () =>
          stageFromCatalog(item, false, config, status),
        );

        const packBtn = el(
          'button',
          'button button--small',
          Drupal.t('Import full pack'),
        );
        packBtn.type = 'button';
        packBtn.addEventListener('click', () =>
          stageFromCatalog(item, true, config, status),
        );

        actions.append(oneBtn, packBtn);
        card.appendChild(actions);
        grid.appendChild(card);
      });
    };

    try {
      if (!cachedCatalog) {
        const raw = await fetchJsonWithFallback(config.catalogUrls || []);
        cachedCatalog = flattenCatalog(raw);
      }

      const categories = [...new Set(cachedCatalog.map((i) => i.category).filter(Boolean))].sort();
      categories.forEach((catName) => {
        const opt = el('option', '', catName);
        opt.value = catName;
        catSelect.appendChild(opt);
      });

      searchInput.addEventListener('input', () => renderList(cachedCatalog));
      catSelect.addEventListener('change', () => renderList(cachedCatalog));
      renderList(cachedCatalog);
    } catch (error) {
      status.textContent = Drupal.t(
        'Could not load the online catalog (@err). You can still paste or upload JSON offline.',
        { '@err': error.message || String(error) },
      );
    }
  }

  /**
   * Returns the latest Coloration admin payload, merging any AJAX settings.
   *
   * @param {object} [settings]
   *   Optional Drupal settings passed to Drupal.behaviors.attach().
   *
   * @return {object|null}
   *   Active colorationAdmin configuration object, or null if unavailable.
   */
  function getAdminConfig(settings) {
    const incoming = settings && settings.colorationAdmin;
    if (incoming && incoming.palettes) {
      drupalSettings.colorationAdmin = {
        ...(drupalSettings.colorationAdmin || {}),
        ...incoming,
        palettes: {
          ...((drupalSettings.colorationAdmin && drupalSettings.colorationAdmin.palettes) || {}),
          ...incoming.palettes,
        },
      };
    }
    const current = drupalSettings.colorationAdmin;
    return current && current.palettes ? current : null;
  }

  Drupal.behaviors.colorationAdmin = {
    attach(context, settings) {
      const initialConfig = getAdminConfig(settings);
      if (!initialConfig) {
        return;
      }

      // 1. Live "one of everything" palette specimen preview.
      once('coloration-preview', '[data-coloration-preview-section]', context).forEach(
        (section) => {
          const select = section.querySelector('[data-coloration-preview-select]');
          const host = section.querySelector('[data-coloration-specimen]');
          const modeButtons = section.querySelectorAll('[data-coloration-preview-mode]');
          const contrastBtn = section.querySelector('[data-coloration-preview-contrast]');
          const exportBtn = section.querySelector('[data-coloration-preview-export]');
          if (!select || !host) {
            return;
          }

          let activeMode = initialConfig.defaultMode === 'dark' ? 'dark' : 'light';

          const sync = () => {
            const config = getAdminConfig();
            const palette = config && config.palettes[select.value];
            if (!palette) {
              return;
            }
            modeButtons.forEach((btn) => {
              btn.setAttribute(
                'aria-pressed',
                btn.dataset.colorationPreviewMode === activeMode ? 'true' : 'false',
              );
            });
            renderSpecimen(host, palette, activeMode);
          };

          select.addEventListener('change', sync);
          modeButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
              activeMode = btn.dataset.colorationPreviewMode === 'dark' ? 'dark' : 'light';
              sync();
            });
          });

          if (contrastBtn) {
            contrastBtn.addEventListener('click', () => {
              const config = getAdminConfig();
              const palette = config && config.palettes[select.value];
              if (palette) {
                showContrastModal(palette, contrastBtn);
              }
            });
          }

          if (exportBtn) {
            exportBtn.addEventListener('click', () => {
              const config = getAdminConfig();
              const palette = config && config.palettes[select.value];
              if (palette) {
                showExportModal(palette, exportBtn);
              }
            });
          }

          // Sync live preview when admin changes the Site Default palette dropdown.
          const defaultSelect = document.querySelector(
            'select[name="coloration_settings[defaults][default_palette]"]',
          );
          if (defaultSelect) {
            defaultSelect.addEventListener('change', () => {
              const config = getAdminConfig();
              if (config && config.palettes[defaultSelect.value]) {
                select.value = defaultSelect.value;
                sync();
              }
            });
          }

          sync();
        },
      );

      // 2. Per-row Preview button scrolls/updates the live specimen cleanly.
      once('coloration-row-preview', '[data-coloration-preview-palette]', context).forEach(
        (btn) => {
          btn.addEventListener('click', () => {
            const config = getAdminConfig();
            const id = btn.dataset.colorationPreviewPalette;
            const section = document.querySelector('[data-coloration-preview-section]');
            const select = section?.querySelector('[data-coloration-preview-select]');
            if (section && select && config && config.palettes[id]) {
              if (section.tagName === 'DETAILS') {
                section.open = true;
              }
              select.value = id;
              select.dispatchEvent(new Event('change'));
              section.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
          });
        },
      );

      // 3. Per-row WCAG 2.2 contrast modal trigger.
      once('coloration-contrast-modal', '[data-coloration-open-contrast]', context).forEach(
        (btn) => {
          btn.addEventListener('click', () => {
            const config = getAdminConfig();
            const palette = config && config.palettes[btn.dataset.colorationOpenContrast];
            if (palette) {
              showContrastModal(palette, btn);
            }
          });
        },
      );

      // 4. Per-row Export JSON modal trigger.
      once('coloration-export-modal', '[data-coloration-open-export]', context).forEach(
        (btn) => {
          btn.addEventListener('click', () => {
            const config = getAdminConfig();
            const palette = config && config.palettes[btn.dataset.colorationOpenExport];
            if (palette) {
              showExportModal(palette, btn);
            }
          });
        },
      );

      // 5. Opt-in Zevarix Themes browser-side catalog toggle & modal trigger.
      once('coloration-remote-toggle', '[data-coloration-remote-toggle]', context).forEach(
        (checkbox) => {
          const syncButton = () => {
            const trigger = document.querySelector('[data-coloration-open-catalog]');
            if (trigger) {
              trigger.disabled = !checkbox.checked;
            }
          };
          checkbox.addEventListener('change', syncButton);
          syncButton();
        },
      );

      once('coloration-catalog-modal', '[data-coloration-open-catalog]', context).forEach(
        (btn) => {
          btn.addEventListener('click', () => {
            const config = getAdminConfig();
            if (!btn.disabled && config) {
              showCatalogModal(config, btn);
            }
          });
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once.remove('coloration-preview', '[data-coloration-preview-section]', context);
      once.remove('coloration-row-preview', '[data-coloration-preview-palette]', context);
      once.remove('coloration-contrast-modal', '[data-coloration-open-contrast]', context);
      once.remove('coloration-export-modal', '[data-coloration-open-export]', context);
      once.remove('coloration-remote-toggle', '[data-coloration-remote-toggle]', context);
      once.remove('coloration-catalog-modal', '[data-coloration-open-catalog]', context);
    },
  };
})(Drupal, drupalSettings, once);
