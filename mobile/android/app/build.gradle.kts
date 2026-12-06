import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Release signing: android/key.properties (gitignored) with storeFile,
// storePassword, keyAlias, keyPassword. See docs/release/ANDROID_RELEASE_CHECKLIST.md.
val keystoreProperties = Properties()
val keystorePropertiesFile = rootProject.file("key.properties")
val hasReleaseKey = keystorePropertiesFile.exists()
if (hasReleaseKey) {
    keystorePropertiesFile.inputStream().use { keystoreProperties.load(it) }
    // Validate WITHOUT printing any value: names of missing keys only.
    val required = listOf("storeFile", "storePassword", "keyAlias", "keyPassword")
    val missing = required.filter { keystoreProperties.getProperty(it).isNullOrBlank() || keystoreProperties.getProperty(it).trim().startsWith("<") }
    if (missing.isNotEmpty()) {
        throw GradleException("android/key.properties is incomplete or still has placeholders for: ${missing.joinToString()}.")
    }
    val store = rootProject.file(keystoreProperties.getProperty("storeFile").trim()).canonicalFile
    if (!store.isFile) {
        throw GradleException("android/key.properties: storeFile does not point at an existing keystore file.")
    }
    val repoRoot = rootProject.projectDir.parentFile.parentFile.canonicalFile
    if (store.path.startsWith(repoRoot.path + File.separator)) {
        throw GradleException("The upload keystore must be stored OUTSIDE the repository (${repoRoot.name}). Move it and update storeFile.")
    }
}

android {
    namespace = "com.onemorerep.mobile"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        // flutter_local_notifications schedules with java.time; desugaring backports it to older Android.
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        // TODO: Specify your own unique Application ID (https://developer.android.com/studio/build/application-id.html).
        applicationId = "com.onemorerep.mobile"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        if (hasReleaseKey) {
            create("release") {
                storeFile = rootProject.file(keystoreProperties.getProperty("storeFile").trim())
                storePassword = keystoreProperties.getProperty("storePassword")
                keyAlias = keystoreProperties.getProperty("keyAlias")
                keyPassword = keystoreProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            if (hasReleaseKey) {
                signingConfig = signingConfigs.getByName("release")
            }
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro",
            )
        }
    }
}

// Opt-in, measurement-only: `-Pomr.unsignedRelease=true` (flutter: `-P omr.unsignedRelease=true`) builds an
// UNSIGNED release (not installable, never signed with the debug key) so size/R8 can be checked before a keystore
// exists. Ignored when key.properties is present; the release is then always signed with the upload key.
val unsignedRelease = !hasReleaseKey && (project.findProperty("omr.unsignedRelease")?.toString() == "true")
if (unsignedRelease) {
    logger.warn("omr.unsignedRelease=true: building an UNSIGNED release for measurement only. It cannot be installed or uploaded.")
}

// Never sign a release with the debug key: fail fast when key.properties is missing.
gradle.taskGraph.whenReady {
    val releaseRequested = allTasks.any { task ->
        task.project == project &&
            (task.name.startsWith("assembleRelease") ||
                task.name.startsWith("bundleRelease") ||
                task.name.startsWith("packageRelease") ||
                task.name.startsWith("validateSigningRelease"))
    }
    if (releaseRequested && !hasReleaseKey && !unsignedRelease) {
        throw GradleException(
            "Release signing is not configured: android/key.properties is missing. " +
                "Create it (storeFile, storePassword, keyAlias, keyPassword) pointing at your " +
                "upload keystore stored OUTSIDE the repo. See docs/release/ANDROID_RELEASE_CHECKLIST.md.",
        )
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
}
