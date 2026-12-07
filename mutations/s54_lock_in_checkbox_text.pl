# The participation lock goes back into the checkbox's text, its label.
s/\$checkbox->_helpbutton = \$buttons\['participation'\] \. ' ' \. \$checkbox->getHelpButton\(\);/\$checkbox->setText(\$checkbox->getText() . ' ' . \$buttons['participation']);/;
