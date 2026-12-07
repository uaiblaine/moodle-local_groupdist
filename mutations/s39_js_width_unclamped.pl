# A drag or a key sets any width, past the column's minimum and the bounds the clean callback keeps.
s/const held = Math\.min\(Math\.max\(Math\.round\(width\), size\.min, WIDTH_MIN\), WIDTH_MAX\);/const held = Math.round(width);/;
