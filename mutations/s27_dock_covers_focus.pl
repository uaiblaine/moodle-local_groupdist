# The dock shows without reserving its strip, so a row scrolled into view can land under it.
s/reserveDockSpace\(dock, footer\);/dock.dataset.reserved = footer;/;
