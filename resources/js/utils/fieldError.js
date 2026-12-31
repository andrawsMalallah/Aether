/** Laravel sends a list of messages for each field; a field shows the first. */
export function firstMessage(error) {
    return Array.isArray(error) ? error[0] : error;
}
