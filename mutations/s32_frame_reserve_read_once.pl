# The reservation is read once, so it goes stale when a column or the window changes size.
s/observer\.observe\(lead\);//;
