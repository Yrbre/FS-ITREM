import type { route as ziggyRoute } from 'ziggy-js';

declare global {
    // Disuntik oleh directive @routes di app.blade.php.
    var route: typeof ziggyRoute;
}

export {};
