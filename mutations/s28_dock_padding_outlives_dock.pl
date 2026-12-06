# The scroll padding stays once the dock is hidden.
s/reserveDockSpace\(dock, 0\);/dock.dataset.reserved = 0;/;
