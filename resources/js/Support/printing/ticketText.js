import { ticketFromServer, ticketLayout } from './ticketLayout.js';

/**
 * The ticket as plain text, ready to paste in WhatsApp or in a chat.
 *
 * It is the same list of lines the printer receives: codes are written as their
 * value (a link stays tappable), images cannot travel as text and are skipped,
 * and the blank lines fed before the cut are not part of the message.
 */
export function ticketToText(ticket = {}) {
    const lines = ticketLayout(ticketFromServer(ticket)).reduce((result, op) => {
        if (op.type === 'text') {
            result.push(op.text);
        } else if (op.type === 'symbol') {
            result.push(op.value);
        } else if (op.type === 'blank') {
            result.push('');
        }

        // An image has no text: it adds no line to the message.
        return result;
    }, []);

    while (lines.length > 0 && lines[lines.length - 1].trim() === '') {
        lines.pop();
    }

    return lines.join('\n');
}
