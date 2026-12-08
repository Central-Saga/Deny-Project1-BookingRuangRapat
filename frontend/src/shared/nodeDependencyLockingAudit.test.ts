import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

describe('Node & Dependency Locking Audit (Audit 496 Parameter SUS - Issue #183)', () => {
  const rootDir = path.resolve(__dirname, '../../..');
  const frontendDir = path.resolve(rootDir, 'frontend');
  const ciWorkflowPath = path.resolve(rootDir, '.github/workflows/ci.yml');

  it('pins Node version in .nvmrc and .node-version matching CI (20)', () => {
    expect(fs.existsSync(ciWorkflowPath)).toBe(true);
    const ciContent = fs.readFileSync(ciWorkflowPath, 'utf8');
    const ciMatch = ciContent.match(/node-version:\s*(\d+)/);
    const ciNodeVersion = ciMatch ? ciMatch[1] : '20';

    // Root .nvmrc and .node-version
    const rootNvmrcPath = path.resolve(rootDir, '.nvmrc');
    const rootNodeVersionPath = path.resolve(rootDir, '.node-version');
    expect(fs.existsSync(rootNvmrcPath)).toBe(true);
    expect(fs.existsSync(rootNodeVersionPath)).toBe(true);
    expect(fs.readFileSync(rootNvmrcPath, 'utf8').trim()).toBe(ciNodeVersion);
    expect(fs.readFileSync(rootNodeVersionPath, 'utf8').trim()).toBe(ciNodeVersion);

    // Frontend .nvmrc and .node-version
    const frontendNvmrcPath = path.resolve(frontendDir, '.nvmrc');
    const frontendNodeVersionPath = path.resolve(frontendDir, '.node-version');
    expect(fs.existsSync(frontendNvmrcPath)).toBe(true);
    expect(fs.existsSync(frontendNodeVersionPath)).toBe(true);
    expect(fs.readFileSync(frontendNvmrcPath, 'utf8').trim()).toBe(ciNodeVersion);
    expect(fs.readFileSync(frontendNodeVersionPath, 'utf8').trim()).toBe(ciNodeVersion);
  });

  it('defines engines.node matching CI in root and frontend package.json', () => {
    const ciContent = fs.readFileSync(ciWorkflowPath, 'utf8');
    const ciMatch = ciContent.match(/node-version:\s*(\d+)/);
    const ciNodeVersion = ciMatch ? ciMatch[1] : '20';

    // Root package.json
    const rootPkg = JSON.parse(fs.readFileSync(path.resolve(rootDir, 'package.json'), 'utf8'));
    expect(rootPkg.engines).toBeDefined();
    expect(rootPkg.engines.node).toBe(ciNodeVersion);

    // Frontend package.json
    const frontendPkg = JSON.parse(fs.readFileSync(path.resolve(frontendDir, 'package.json'), 'utf8'));
    expect(frontendPkg.engines).toBeDefined();
    expect(frontendPkg.engines.node).toBe(ciNodeVersion);

    // Root package-lock.json
    const rootLock = JSON.parse(fs.readFileSync(path.resolve(rootDir, 'package-lock.json'), 'utf8'));
    expect(rootLock.packages[''].engines.node).toBe(ciNodeVersion);

    // Frontend package-lock.json
    const frontendLock = JSON.parse(fs.readFileSync(path.resolve(frontendDir, 'package-lock.json'), 'utf8'));
    expect(frontendLock.packages[''].engines.node).toBe(ciNodeVersion);
  });

  it('verifies lockfiles exist and lock dependencies', () => {
    const rootLockPath = path.resolve(rootDir, 'package-lock.json');
    const frontendLockPath = path.resolve(frontendDir, 'package-lock.json');
    const composerLockPath = path.resolve(rootDir, 'backend/composer.lock');

    expect(fs.existsSync(rootLockPath)).toBe(true);
    expect(fs.existsSync(frontendLockPath)).toBe(true);
    expect(fs.existsSync(composerLockPath)).toBe(true);

    const rootLock = JSON.parse(fs.readFileSync(rootLockPath, 'utf8'));
    const frontendLock = JSON.parse(fs.readFileSync(frontendLockPath, 'utf8'));
    const composerLock = JSON.parse(fs.readFileSync(composerLockPath, 'utf8'));

    expect(rootLock.packages).toBeDefined();
    expect(frontendLock.packages).toBeDefined();
    expect(composerLock.packages).toBeDefined();
    expect(Array.isArray(composerLock.packages)).toBe(true);
    expect(composerLock.packages.length).toBeGreaterThan(0);
  });

  it('confirms audit evidence returns "ada & sama dengan CI"', () => {
    const ciContent = fs.readFileSync(ciWorkflowPath, 'utf8');
    const ciMatch = ciContent.match(/node-version:\s*(\d+)/);
    const ciNodeVersion = ciMatch ? ciMatch[1] : '20';

    const rootNvmrcPath = path.resolve(rootDir, '.nvmrc');
    const rootPkg = JSON.parse(fs.readFileSync(path.resolve(rootDir, 'package.json'), 'utf8'));

    const pin = fs.existsSync(rootNvmrcPath) ? fs.readFileSync(rootNvmrcPath, 'utf8').trim() : '-';
    const enginesNode = rootPkg.engines?.node ?? '-';

    const status = pin !== '-' && enginesNode !== '-' && pin === ciNodeVersion && enginesNode === ciNodeVersion
      ? 'ada & sama dengan CI'
      : 'tidak lulus';

    expect(pin).toBe(ciNodeVersion);
    expect(enginesNode).toBe(ciNodeVersion);
    expect(status).toBe('ada & sama dengan CI');
  });

  it('aligns frontend Dockerfile Node version, CI deterministic installs (npm ci / composer install), PHP version, and .gitignore lockfile tracking', () => {
    const ciContent = fs.readFileSync(ciWorkflowPath, 'utf8');
    const ciNodeMatch = ciContent.match(/node-version:\s*["']?(\d+)["']?/);
    const ciNodeVersion = ciNodeMatch ? ciNodeMatch[1] : '20';

    // 1. frontend/Dockerfile memakai major version Node yang sama dengan CI
    const frontendDockerfile = fs.readFileSync(path.resolve(frontendDir, 'Dockerfile'), 'utf8');
    const dockerNodeMatches = [...frontendDockerfile.matchAll(/FROM\s+node:(\d+)-alpine/gi)];
    expect(dockerNodeMatches.length).toBeGreaterThanOrEqual(2);
    for (const match of dockerNodeMatches) {
      expect(match[1]).toBe(ciNodeVersion);
    }

    // 2. CI memakai npm ci (bukan npm install) dan composer install (bukan composer update)
    expect(ciContent).toMatch(/\bnpm\s+ci\b/);
    expect(ciContent).not.toMatch(/\bnpm\s+install\b/);
    expect(ciContent).toMatch(/\bcomposer\s+install\b/);
    expect(ciContent).not.toMatch(/\bcomposer\s+update\b/);

    // 3. Konsistensi versi PHP antara CI, backend/Dockerfile, dan backend/composer.json
    const ciPhpMatch = ciContent.match(/php-version:\s*["']?(\d+\.\d+)["']?/);
    expect(ciPhpMatch).not.toBeNull();
    const ciPhpVersion = ciPhpMatch![1];

    const backendDockerfile = fs.readFileSync(path.resolve(rootDir, 'backend/Dockerfile'), 'utf8');
    expect(backendDockerfile).toContain(`FROM php:${ciPhpVersion}-fpm`);

    const composerJson = JSON.parse(fs.readFileSync(path.resolve(rootDir, 'backend/composer.json'), 'utf8'));
    expect(composerJson.require?.php).toMatch(/^\^8\.[23]/);

    // 4. .gitignore tidak mengabaikan package-lock.json atau composer.lock
    const gitignorePaths = [
      path.resolve(rootDir, '.gitignore'),
      path.resolve(frontendDir, '.gitignore'),
      path.resolve(rootDir, 'backend/.gitignore'),
    ];
    for (const giPath of gitignorePaths) {
      if (fs.existsSync(giPath)) {
        const giContent = fs.readFileSync(giPath, 'utf8');
        expect(giContent).not.toMatch(/^package-lock\.json$/m);
        expect(giContent).not.toMatch(/^composer\.lock$/m);
      }
    }
  });
});
