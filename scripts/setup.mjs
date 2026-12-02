// Prepares the frontend toolchain. The Pterodactyl SDK (@pterodactyl/sdk) is not published to npm, so it is
// linked from a checkout of the panel at tag v2.0.0-beta.4 (the same way `p:extension:make` links it).
//
//   PTERODACTYL_PANEL_PATH  panel checkout (default: ../pterodactyl-panel, next to this repository)
//   npm run setup           install this extension's dependencies and link the SDK
//   SETUP_PANEL=1 npm run setup   also install the panel's dependencies and build what the SDK needs
//
// All installs use --ignore-scripts: nothing from a dependency's install hooks runs.
import { execFileSync } from 'node:child_process';
import { existsSync, lstatSync, mkdirSync, readFileSync, rmSync, symlinkSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const panel = resolve(root, process.env.PTERODACTYL_PANEL_PATH ?? '../pterodactyl-panel');
const sdk = resolve(panel, 'packages/sdk');
const npm = process.platform === 'win32' ? 'npm.cmd' : 'npm';
const run = (args, cwd) => execFileSync(npm, args, { cwd, stdio: 'inherit', shell: process.platform === 'win32' });

if (!existsSync(resolve(sdk, 'package.json'))) {
    console.error(`Panel checkout not found at ${panel}.\nClone https://github.com/pterodactyl/panel at tag v2.0.0-beta.4 and set PTERODACTYL_PANEL_PATH.`);
    process.exit(1);
}

if (process.env.SETUP_PANEL === '1' || !existsSync(resolve(panel, 'node_modules'))) {
    run(['ci', '--ignore-scripts', '--no-audit', '--no-fund'], panel);
}
if (process.env.SETUP_PANEL === '1' || !existsSync(resolve(sdk, 'testing-runtime')) || !existsSync(resolve(sdk, 'core-classes.txt'))) {
    run(['run', 'sdk:generate'], panel);
    run(['run', 'sdk:testing'], panel);
}

run(['ci', '--ignore-scripts', '--no-audit', '--no-fund'], root);

const link = resolve(root, 'node_modules/@pterodactyl/sdk');
mkdirSync(dirname(link), { recursive: true });
try {
    lstatSync(link);
    rmSync(link, { recursive: true, force: true });
} catch {}
symlinkSync(sdk, link, process.platform === 'win32' ? 'junction' : 'dir');

const version = JSON.parse(readFileSync(resolve(sdk, 'package.json'), 'utf8')).version;
console.log(`Linked @pterodactyl/sdk ${version} -> ${sdk}`);
