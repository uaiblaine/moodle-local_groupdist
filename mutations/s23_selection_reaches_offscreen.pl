# A re-read of the same page keeps selected ids it no longer draws.
s/^        \[\.\.\.state\.picked\]\.filter\(\(id\) => !state\.pageids\.includes\(id\)\)\.forEach\(\(id\) => state\.picked\.delete\(id\)\);\n//m;
