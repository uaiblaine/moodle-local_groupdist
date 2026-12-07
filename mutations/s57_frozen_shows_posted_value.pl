# The frozen visibility shows the posted value, not the stored one.
s/^\s*\$mform->getElement\('visibility'\)->setValue\(\(int\) \$group->visibility\);\n//m;
