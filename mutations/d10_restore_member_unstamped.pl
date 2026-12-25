# The membership comes back as if it had been added by hand.
s/\(int\) \$data->userid, 'local_groupdist', \(int\) \$data->itemid\);/(int) \$data->userid);/;
