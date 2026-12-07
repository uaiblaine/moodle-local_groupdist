# "Set a value..." offers a secret field whose values the page does not hold.
s/const off = option\.dataset\.secret === '1' && !state\.loadedkeys\.has\(option\.dataset\.colkey\);/const off = false;/;
