# Serve the rows of hidden groups in a window again.
s/AND ru\.groupid = :groupid \{\$where\} \{\$hiddenwhere\}/AND ru.groupid = :groupid {\$where}/;
