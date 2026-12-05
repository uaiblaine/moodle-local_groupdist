# The run list names a deleted applier again.
s/ && \$record->userdeleted !== null && empty\(\$record->userdeleted\)\);/ \&\& \$record->userdeleted !== null);/;
