export function formatPhone(value) {
    let digits = String(value || '').replace(/\D/g, '');
    if (/^[78]/.test(digits) && (digits.length === 11 || String(value).startsWith('+7'))) digits = digits.slice(1);
    digits = digits.slice(0, 10);
    if (!digits) return '';
    const area = digits.slice(0, 3);
    const first = digits.slice(3, 6);
    const second = digits.slice(6, 8);
    const last = digits.slice(8);
    return '+7 (' + area + (first ? ') ' + first : '') + (second ? '-' + second : '') + (last ? '-' + last : '');
}
