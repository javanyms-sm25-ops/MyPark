<?php

// List approved MyPark private parking fines here in sen, keyed by violation reason.
// Supported keys: no_active_session, wrong_bay, obstruction, other.
// Omit a reason to keep manual amount entry. Set values within the existing fine limits.
return array_fill_keys(['no_active_session', 'wrong_bay', 'obstruction', 'other'], 3000);
