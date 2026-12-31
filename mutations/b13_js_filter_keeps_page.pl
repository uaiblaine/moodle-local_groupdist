# A filter chosen on the third page shows the third page of its own list.
s/const applyView = \(\) => \{\n    state\.page = 0;\n/const applyView = () => {\n/;
