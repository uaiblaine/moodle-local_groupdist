# "Apply to all" fills every loaded row, filtered out or not.
s/^    filtered\(\)\.forEach\(\(row\) => \{$/    [...state.rows.values()].forEach((row) => {/m;
