import createClient from 'openapi-fetch';
/** The public statuses, in the order a report moves through them. */
export const PUBLIC_STATUSES = ['received', 'under_review', 'planned', 'in_progress', 'completed', 'closed'];
/**
 * Create a client for Heckler's JSON API.
 *
 * `baseUrl` is the host's `heckler.routes.prefix` URL, for example
 * `https://app.test/api/heckler`: the client assumes no prefix.
 */
export function createHecklerClient(options) {
    return createClient(options);
}
