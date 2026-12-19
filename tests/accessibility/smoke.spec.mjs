import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

test.describe('Coloration WCAG 2.2 AA & Appearance Smoke', () => {
  test('passes axe-core WCAG 2.2 AA in light and dark modes', async ({
    page,
  }) => {
    await page.goto('/');

    const html = page.locator('html');
    await expect(html).toHaveAttribute('data-coloration', 'slate');

    for (const mode of ['light', 'dark']) {
      await page.locator(`[data-zevarix-mode="${mode}"]`).first().click();
      await expect(html).toHaveAttribute('data-theme', mode);

      const results = await new AxeBuilder({ page })
        .withTags(WCAG_TAGS)
        .analyze();
      const blocking = results.violations.filter((v) =>
        ['serious', 'critical'].includes(v.impact || ''),
      );
      expect(blocking, `WCAG violations in ${mode} mode`).toEqual([]);
    }
  });

  test('switches palettes and avoids horizontal overflow across viewports', async ({
    page,
  }) => {
    await page.goto('/');

    const select = page.locator('[data-zevarix-palette-select]').first();
    await select.selectOption('sonoran-dusk');
    await expect(page.locator('html')).toHaveAttribute(
      'data-coloration',
      'sonoran-dusk',
    );

    for (const width of [1280, 640, 320]) {
      await page.setViewportSize({ width, height: 800 });
      const overflow = await page.evaluate(
        () =>
          document.documentElement.scrollWidth -
          document.documentElement.clientWidth,
      );
      expect(overflow, `Overflow at ${width}px`).toBeLessThanOrEqual(0);
    }
  });

  test('degrades safely when localStorage throws', async ({ context }) => {
    await context.addInitScript(() => {
      Object.defineProperty(window, 'localStorage', {
        configurable: true,
        get() {
          throw new DOMException('Blocked', 'SecurityError');
        },
      });
    });

    const page = await context.newPage();
    const pageErrors = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));
    await page.goto('/');
    expect(pageErrors, 'No uncaught page errors when localStorage throws').toEqual(
      [],
    );
    await page.locator('[data-zevarix-mode="dark"]').first().click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  });
});
