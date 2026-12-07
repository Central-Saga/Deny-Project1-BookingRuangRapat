import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';

/**
 * Frontend Environment Configuration Audit Test (Audit 496 Parameter SUS - Issue #180).
 */
describe('EnvironmentConfigurationAudit - Frontend', () => {
  it('documents 100% of process.env variables used in frontend source and config in .env.example', () => {
    const frontendRoot = path.resolve(__dirname, '../..');
    const envExamplePath = path.join(frontendRoot, '.env.example');
    expect(fs.existsSync(envExamplePath)).toBe(true);

    const content = fs.readFileSync(envExamplePath, 'utf-8');
    const documentedKeys = new Set<string>();
    for (const rawLine of content.split(/\r?\n/)) {
      const cleaned = rawLine.trim().replace(/^#\s*/, '');
      const match = cleaned.match(/^([A-Z0-9_]+)=/);
      if (match) {
        documentedKeys.add(match[1]);
      }
    }

    const usedVars = new Set<string>();
    const collectProcessEnv = (targetPath: string) => {
      if (!fs.existsSync(targetPath)) return;
      const stat = fs.statSync(targetPath);
      if (stat.isDirectory()) {
        for (const entry of fs.readdirSync(targetPath, { withFileTypes: true })) {
          collectProcessEnv(path.join(targetPath, entry.name));
        }
        return;
      }
      if (!/\.(ts|tsx|js|mjs|cjs)$/.test(targetPath) || /\.test\./.test(targetPath)) {
        return;
      }
      const source = fs.readFileSync(targetPath, 'utf-8');
      for (const m of source.matchAll(/process\.env\.([A-Z0-9_]+)/g)) {
        usedVars.add(m[1]);
      }
    };

    collectProcessEnv(path.join(frontendRoot, 'src'));
    collectProcessEnv(path.join(frontendRoot, 'playwright.config.ts'));
    collectProcessEnv(path.join(frontendRoot, 'next.config.ts'));

    expect(usedVars.size).toBeGreaterThanOrEqual(4);

    const missingVars = [...usedVars].filter((v) => !documentedKeys.has(v));
    expect(
      missingVars,
      `Seluruh process.env.* harus terdokumentasi di frontend/.env.example. Hilang: ${missingVars.join(', ')}`
    ).toEqual([]);
  });

  it('provides templates for development, production, test, and local environments', () => {
    const requiredFiles = [
      '.env.example',
      '.env.development.example',
      '.env.production.example',
      '.env.test.example',
      '.env.local.example',
    ];

    for (const file of requiredFiles) {
      const filePath = path.resolve(__dirname, '../../', file);
      expect(fs.existsSync(filePath), `File ${file} should exist in frontend`).toBe(true);

      const content = fs.readFileSync(filePath, 'utf-8');
      expect(content).toMatch(/NEXT_PUBLIC_API_URL=/);
    }
  });

  it('configures distinct API URLs for development and production templates', () => {
    const devPath = path.resolve(__dirname, '../../.env.development.example');
    const prodPath = path.resolve(__dirname, '../../.env.production.example');

    const devContent = fs.readFileSync(devPath, 'utf-8');
    const prodContent = fs.readFileSync(prodPath, 'utf-8');

    expect(devContent).toMatch(/localhost/);
    expect(prodContent).toMatch(/https:\/\//);
  });
});
