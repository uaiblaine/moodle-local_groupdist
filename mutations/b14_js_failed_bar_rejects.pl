# A bar that cannot be fetched stops the page.
s/\}\)\.catch\(\(\) => \{\n        element\.hidden = true;\n        return null;\n    \}\)/})/;
