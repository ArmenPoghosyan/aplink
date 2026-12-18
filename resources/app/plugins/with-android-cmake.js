const fs = require('fs');
const path = require('path');
const { withDangerousMod } = require('expo/config-plugins');

/**
 * The CMake every native Android module is built with. Its ninja 1.12 handles paths longer than 260 characters;
 * the ninja 1.10 of Gradle's default CMake 3.22.1 fails on Windows with "ninja: error: mkdir(...): No such file or directory"
 */
const cmake_version = '3.31.6';

/**
 * Windows only: on every prebuild, writes cmake.dir into android/local.properties, so the build uses CMake 3.31.6.
 * The android folder is generated and git-ignored, so this plugin is what keeps the setting in git for every developer
 */
function with_android_cmake(config) {
	return withDangerousMod(config, [
		'android',
		async (config) => {
			if (process.platform !== 'win32') {
				return config;
			}

			const sdk_dir = process.env.ANDROID_HOME || process.env.ANDROID_SDK_ROOT || path.join(process.env.LOCALAPPDATA || '', 'Android', 'Sdk');
			const cmake_dir = path.join(sdk_dir, 'cmake', cmake_version);

			if (!fs.existsSync(path.join(cmake_dir, 'bin', 'ninja.exe'))) {
				throw new Error(`CMake ${cmake_version} is not installed in ${sdk_dir}. Install it in Android Studio: SDK Manager > SDK Tools > CMake (tick "Show Package Details").`);
			}

			const file = path.join(config.modRequest.platformProjectRoot, 'local.properties');
			const lines = fs.existsSync(file)
				? fs.readFileSync(file, 'utf8').split(/\r?\n/).filter((line) => line && !line.startsWith('cmake.dir='))
				: [];

			lines.push('cmake.dir=' + cmake_dir.replace(/\\/g, '/'));
			fs.writeFileSync(file, lines.join('\n') + '\n');

			return config;
		},
	]);
}

module.exports = with_android_cmake;
