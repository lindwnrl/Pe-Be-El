#!/usr/bin/env sh
# Jalankan demo:  ./run.sh
# Jalankan uji :  ./run.sh test
set -eu

cd "$(dirname "$0")"
rm -rf out
mkdir -p out

find src test -name '*.java' -print > out/sources.txt
javac -encoding UTF-8 -d out @out/sources.txt

if [ "${1:-}" = "test" ]; then
    java -cp out ninarasa.UjiNinaRasa
else
    java -cp out ninarasa.Main
fi
