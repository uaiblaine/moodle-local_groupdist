# A value holding an escape sequence reads as another value.
s/\[\x22\\x1E\x22 => \x22\\x1E1\x22, /[/;
