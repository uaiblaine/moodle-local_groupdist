# Showing a secret column does not read the rows again.
s/const unloaded = \[\.\.\.state\.shown\]\.filter\(\(key\) => state\.secretkeys\.has\(key\) && !state\.loadedkeys\.has\(key\)\);/const unloaded = [];/;
