/**
 * Strip invalid characters from a phone input while preserving digits,
 * optional formatting characters (spaces, hyphens, parentheses), and an
 * optional leading '+' prefix.
 */
export function sanitizePhoneInput(
    raw: string | null | undefined,
    allowLeadingPlus = true,
): string {
    const value = raw ?? '';

    if (value === '') {
        return '';
    }

    const hasLeadingPlus =
        allowLeadingPlus && value.trimStart().startsWith('+');
    const cleanedBody = value.replace(/[^0-9\s\-()]/g, '');

    return hasLeadingPlus ? `+${cleanedBody}` : cleanedBody;
}
