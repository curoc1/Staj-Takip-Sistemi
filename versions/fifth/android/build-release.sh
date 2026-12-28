#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
bundle="$HOME/.local/android-build"
sdk=${ANDROID_HOME:-${ANDROID_SDK_ROOT:-$bundle/android-sdk}}
jdk=${JAVA_HOME:-$bundle/jdks/jdk-17.0.19+10}
export JAVA_HOME="$jdk" PATH="$jdk/bin:$PATH"
bt="$sdk/build-tools/36.0.0"
platform="$sdk/platforms/android-36/android.jar"
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
mkdir -p "$scratch/classes" "$scratch/dex" dist
"$bt/aapt2" compile --dir src/main/res -o "$scratch/res.zip"
"$bt/aapt2" link -I "$platform" --manifest src/main/AndroidManifest.xml --min-sdk-version 29 \
    --target-sdk-version 36 -o "$scratch/base.apk" "$scratch/res.zip"
javac -encoding UTF-8 --release 8 -classpath "$platform" -d "$scratch/classes" \
    src/main/java/com/stajtakipsistemi/okul/*.java
jar cf "$scratch/classes.jar" -C "$scratch/classes" .
"$bt/d8" --release --min-api 29 --lib "$platform" --output "$scratch/dex" "$scratch/classes.jar"
(cd "$scratch/dex" && zip -q -0 ../base.apk classes.dex)
"$bt/zipalign" -f 4 "$scratch/base.apk" "$scratch/STS-Okul-release-unsigned.apk"
"$bt/zipalign" -c 4 "$scratch/STS-Okul-release-unsigned.apk"
mv "$scratch/STS-Okul-release-unsigned.apk" dist/
