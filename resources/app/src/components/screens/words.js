// Small wording helpers the screens share

// e.g. "1 device", "3 devices"
export const pluralize = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// A list's parts that are there, in a line: e.g. "2 automations · 1 off"
export const in_a_line = (parts) => parts.filter(Boolean).join(' · ');
