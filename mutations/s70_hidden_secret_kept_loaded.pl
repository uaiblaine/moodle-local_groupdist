# A secret column hidden and shown again is not read again.
s/\[\.\.\.state\.loadedkeys\]\.filter\(\(key\) => !state\.shown\.has\(key\)\)\.forEach\(\(key\) => state\.loadedkeys\.delete\(key\)\);//;
