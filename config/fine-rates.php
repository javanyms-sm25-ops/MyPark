<?php

// Configure compound amounts in sen, keyed by violation reason.
// Supported keys: no_active_session, wrong_bay, obstruction, other.
// Omit a reason to keep manual amount entry. Set values within the existing fine limits.
return [
    'no_active_session' => 3000,
    'wrong_bay' => 5000,
    'obstruction' => 10000,
];
