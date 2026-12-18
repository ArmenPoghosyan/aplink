// Moves the release builds of the last Gradle run to apks/<app>/build/ at the repository root: each APK
// (android/app/build/outputs/apk/release) as <app>-<version>-<abi>.apk and the App Bundle
// (android/app/build/outputs/bundle/release) as <app>-<version>.aab. A new APK replaces the old APKs there, a new
// bundle the old bundle. Run by `npm run build:apk` and `npm run build:release` after the build. An app checked
// out on its own (not under applications/) gets apks/ inside its own folder.
import { existsSync, mkdirSync, readdirSync, readFileSync, renameSync, rmSync } from 'node:fs';
import { basename, dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const app_dir = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const app_name = basename(app_dir);
const root = basename(dirname(app_dir)) === 'applications' ? resolve(app_dir, '..', '..') : app_dir;
const outputs_dir = join(app_dir, 'android', 'app', 'build', 'outputs');
const out_dir = join(root, 'apks', app_name, 'build');
const version = JSON.parse(readFileSync(join(app_dir, 'app.json'), 'utf8')).expo?.version ?? 'build';

// The files of one kind the last build wrote
const built = (folder, extension) => {
	const path = join(outputs_dir, folder, 'release');
	return existsSync(path) ? readdirSync(path).filter((file) => file.endsWith(extension)).map((file) => join(path, file)) : [];
};

const KINDS = [
	// app-arm64-v8a-release.apk -> <app>-<version>-arm64-v8a.apk
	{ extension: '.apk', files: built('apk', '.apk'), name: (file) => `${app_name}-${version}-${basename(file, '.apk').replace(/^app-/, '').replace(/-release$/, '')}.apk` },
	{ extension: '.aab', files: built('bundle', '.aab'), name: () => `${app_name}-${version}.aab` },
];

if (KINDS.every((kind) => !kind.files.length)) {
	console.error(`No APK or App Bundle in ${outputs_dir}`);
	process.exit(1);
}

mkdirSync(out_dir, { recursive: true });

for (const kind of KINDS.filter((kind) => kind.files.length)) {
	for (const old_file of readdirSync(out_dir).filter((file) => file.endsWith(kind.extension))) {
		rmSync(join(out_dir, old_file), { force: true });
	}

	for (const file of kind.files) {
		const target = join(out_dir, kind.name(file));
		renameSync(file, target);
		console.log(`${basename(file)} -> ${target}`);
	}
}

console.log(`Moved to ${out_dir}`);
