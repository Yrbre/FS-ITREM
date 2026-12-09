<?php

// Route vendor/internal tidak perlu diketahui browser.
return [
    'except' => ['storage.*', 'ignition.*', 'sanctum.*', 'debugbar.*', 'telescope.*', 'horizon.*'],
];
