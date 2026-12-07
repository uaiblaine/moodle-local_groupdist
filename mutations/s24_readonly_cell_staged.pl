# A read-only or absent editor takes a staged value.
s/if \(!cell \|\| \(cell\.iscore \? !cell\.iseditor : \(cell\.isreadonly \|\| cell\.withheld\)\)\) \{/if (!cell) {/;
