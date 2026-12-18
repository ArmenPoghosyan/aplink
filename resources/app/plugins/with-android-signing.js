const { withAppBuildGradle } = require('expo/config-plugins');

// The marks that show the block is in android/app/build.gradle
const marker = '// Upload key for Google Play (plugins/with-android-signing.js)';
const end_marker = '// End of the upload key (plugins/with-android-signing.js)';

/**
 * Release builds (APK and the App Bundle for Google Play) are signed with the upload key when the developer's own
 * ~/.gradle/gradle.properties names it: APLINK_UPLOAD_STORE_FILE, APLINK_UPLOAD_KEY_ALIAS,
 * APLINK_UPLOAD_STORE_PASSWORD and APLINK_UPLOAD_KEY_PASSWORD. The key and its passwords never go into the
 * repo. Without them release builds keep the debug key, which Google Play refuses but a phone installs.
 */
function with_android_signing(config) {
	return withAppBuildGradle(config, (config) => {
		let gradle = config.modResults.contents;

		// A block from an earlier prebuild is replaced, so a change here reaches android/ without --clean
		const start = gradle.indexOf(marker);
		if (start !== -1) {
			const end = gradle.indexOf(end_marker, start);
			if (end === -1) {
				throw new Error('with-android-signing: android/app/build.gradle has the upload key block without its end mark.');
			}
			gradle = gradle.slice(0, start).trimEnd() + '\n' + gradle.slice(end + end_marker.length).replace(/^\n/, '');
		}

		// At the end of the file, so it comes after the template's release build type and replaces its debug key
		const block = [
			marker,
			"if (findProperty('APLINK_UPLOAD_STORE_FILE')) {",
			'    android {',
			'        signingConfigs {',
			'            upload {',
			"                storeFile file(findProperty('APLINK_UPLOAD_STORE_FILE'))",
			"                storePassword findProperty('APLINK_UPLOAD_STORE_PASSWORD')",
			"                keyAlias findProperty('APLINK_UPLOAD_KEY_ALIAS')",
			"                keyPassword findProperty('APLINK_UPLOAD_KEY_PASSWORD')",
			'            }',
			'        }',
			'        buildTypes {',
			'            release {',
			'                signingConfig signingConfigs.upload',
			'            }',
			'        }',
			'    }',
			'}',
			end_marker,
			'',
		].join('\n');

		config.modResults.contents = `${gradle.trimEnd()}\n\n${block}`;

		return config;
	});
}

module.exports = with_android_signing;
