# The selection survives a change of page, sort, filters, search or scope.
s/^            state\.picked\.clear\(\);\n            state\.view = view;$/            state.view = view;/m;
