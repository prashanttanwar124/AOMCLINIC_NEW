export const IST_TIMEZONE = 'Asia/Kolkata';

function parseTimeToMinutes(timeStr: string): number | null {
    const parts = timeStr.split(':').map(Number);

    if (parts.length < 2 || Number.isNaN(parts[0]) || Number.isNaN(parts[1])) {
        return null;
    }

    return parts[0] * 60 + parts[1];
}

export function getIstDateString(date: Date = new Date()): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: IST_TIMEZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(date);

    const year = parts.find((part) => part.type === 'year')?.value ?? '';
    const month = parts.find((part) => part.type === 'month')?.value ?? '';
    const day = parts.find((part) => part.type === 'day')?.value ?? '';

    return `${year}-${month}-${day}`;
}

export function getIstHour(date: Date = new Date()): number {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: IST_TIMEZONE,
        hour: '2-digit',
        hour12: false,
    }).formatToParts(date);

    const hour = Number(parts.find((part) => part.type === 'hour')?.value ?? '0');

    return hour === 24 ? 0 : hour;
}

export function getIstMinutesOfDay(date: Date = new Date()): number {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: IST_TIMEZONE,
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(date);

    const rawHour = Number(
        parts.find((part) => part.type === 'hour')?.value ?? '0',
    );
    const hour = rawHour === 24 ? 0 : rawHour;
    const minute = Number(
        parts.find((part) => part.type === 'minute')?.value ?? '0',
    );

    return hour * 60 + minute;
}

/**
 * Determine whether booking cutoff (default 15 minutes before clinic session closing)
 * has already passed in Indian Standard Time (Asia/Kolkata).
 */
export function isIstSessionCutoffPassed(
    dateValue: string,
    closingTime?: string | null,
    cutoffAt?: string | null,
    nowMs: number = Date.now(),
    cutoffMinutes: number = 15,
): boolean {
    if (cutoffAt) {
        const cutoffEpoch = Date.parse(cutoffAt);

        if (!Number.isNaN(cutoffEpoch)) {
            return nowMs >= cutoffEpoch;
        }
    }

    const nowDate = new Date(nowMs);
    const todayIst = getIstDateString(nowDate);

    if (dateValue < todayIst) {
        return true;
    }

    if (dateValue > todayIst || !closingTime) {
        return false;
    }

    const closingMinutes = parseTimeToMinutes(closingTime);

    if (closingMinutes === null) {
        return false;
    }

    return getIstMinutesOfDay(nowDate) >= closingMinutes - cutoffMinutes;
}
