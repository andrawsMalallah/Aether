import paths from './routes.json';

/** Address of a named Laravel route. InertiaFoundationTest keeps routes.json in step. */
export function route(name, parameters = {}) {
    if (!(name in paths)) {
        throw new Error(`Unknown route: ${name}`);
    }

    return paths[name].replace(/\{(\w+)\}/g, (placeholder, key) => {
        if (parameters[key] === undefined) {
            throw new Error(`Route ${name} needs "${key}".`);
        }

        return encodeURIComponent(parameters[key]);
    });
}
