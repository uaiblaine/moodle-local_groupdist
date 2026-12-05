# Leave the run warnings out of the privacy metadata.
s/\n\s*\x27warningsjson\x27 => \x27privacy:metadata:local_groupdist_run:warningsjson\x27,//;
