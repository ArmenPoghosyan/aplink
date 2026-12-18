const { withAppBuildGradle } = require('expo/config-plugins');

// The mark that shows the block is in android/app/build.gradle
const marker = '// One APK per processor type (plugins/with-android-abi-splits.js)';

// The processor types that get a release APK: arm64-v8a is every modern phone
const APK_ABIS = ['arm64-v8a'];

/**
 * Release builds make an APK only for the processor types in APK_ABIS (app-arm64-v8a-release.apk) instead of one APK
 * with all four (100+ MB): each phone needs only its own. Debug builds stay a single APK, as `expo run:android`
 * installs that one. An App Bundle for Google Play (bundleRelease) is not affected: Gradle ignores the splits for a
 * bundle, so it keeps all four types and Play splits it by itself.
 */
function with_android_abi_splits(config) {
	return withAppBuildGradle(config, (config) => {
		let gradle = config.modResults.contents;

		if (!gradle.includes('    packagingOptions {')) {
			throw new Error('with-android-abi-splits: android/app/build.gradle has no "packagingOptions {" block to put the splits before.');
		}

		// A block from an earlier prebuild is replaced, so a change here reaches android/ without --clean
		const start = gradle.indexOf(`    ${marker}`);
		if (start !== -1) {
			gradle = gradle.slice(0, start) + gradle.slice(gradle.indexOf('    packagingOptions {', start));
		}

		const block = [
			`    ${marker}`,
			'    splits {',
			'        abi {',
			'            enable gradle.startParameter.taskNames.any { it.toLowerCase().contains("release") }',
			'            reset()',
			`            include ${APK_ABIS.map((abi) => `"${abi}"`).join(', ')}`,
			'            universalApk false',
			'        }',
			'    }',
			'',
		].join('\n');

		config.modResults.contents = gradle.replace('    packagingOptions {', `${block}    packagingOptions {`);

		return config;
	});
}

module.exports = with_android_abi_splits;
