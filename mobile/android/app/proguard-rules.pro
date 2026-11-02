# Flutter's Gradle plugin adds the engine/embedding rules automatically.
# flutter_secure_storage: keep plugin classes (reflection-free, defensive).
-keep class com.it_nomads.fluttersecurestorage.** { *; }
# Optional annotation-only deps referenced by crypto libraries.
-dontwarn com.google.errorprone.annotations.**
-dontwarn javax.annotation.**
-dontwarn com.google.android.play.core.**
