/**
 * Get today's date in YYYY-MM-DD format using Asia/Jakarta timezone.
 * @returns {string} - Date string in YYYY-MM-DD format
 */
export function getTodayWIB() {
    const now = new Date();
    const wibDate = new Date(now.toLocaleString('en-US', { timeZone: 'Asia/Jakarta' }));
    const year = wibDate.getFullYear();
    const month = String(wibDate.getMonth() + 1).padStart(2, '0');
    const day = String(wibDate.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

/**
 * Format date for display in Indonesian locale.
 * @param {string|Date} date
 * @returns {string}
 */
export function formatDate(date) {
    if (!date) return '-';
    return new Date(date).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        timeZone: 'Asia/Jakarta'
    });
}

/**
 * Format datetime for display in Indonesian locale.
 * @param {string|Date} datetime
 * @returns {string}
 */
export function formatDateTime(datetime) {
    if (!datetime) return '-';
    return new Date(datetime).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta'
    });
}
