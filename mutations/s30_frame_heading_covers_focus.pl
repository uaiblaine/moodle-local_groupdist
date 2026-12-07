# The frame reserves no strip for its sticky heading row, so a focused cell can land under it.
s/frame\.style\.setProperty\('scroll-padding-top', head\.offsetHeight \+ 'px'\);//;
