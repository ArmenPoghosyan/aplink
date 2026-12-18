// Colour maths for lights, as the website does it (resources/js/composables/use_color.js).
// Colours are 0xRRGGBB integers, as the boards take them.

// The whites a light can pick, the same range Google Home offers (config/device.php)
export const TEMPERATURE_MIN = 2000;
export const TEMPERATURE_MAX = 9000;
export const TEMPERATURE_STEP = 100;

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

const to_int = (red, green, blue) =>
    (Math.round(clamp(red, 0, 255)) << 16) | (Math.round(clamp(green, 0, 255)) << 8) | Math.round(clamp(blue, 0, 255));

const channels = (value) => [(value >> 16) & 0xff, (value >> 8) & 0xff, value & 0xff];

// The colour a white of the given temperature looks like. Tanner Helland's fit
// of the blackbody colours, the same one the server uses for Google Home.
export function kelvin_to_rgb(kelvin) {
    const t = clamp(kelvin, 1000, 40000) / 100;

    const red = t <= 66 ? 255 : 329.698727446 * Math.pow(t - 60, -0.1332047592);
    const green = t <= 66 ? 99.4708025861 * Math.log(t) - 161.1195681661 : 288.1221695283 * Math.pow(t - 60, -0.0755148492);
    const blue = t >= 66 ? 255 : t <= 19 ? 0 : 138.5177312231 * Math.log(t - 10) - 305.0447927307;

    return to_int(red, green, blue);
}

// The temperature of the white a colour is, or null when it isn't one of them
export function rgb_to_kelvin(value) {
    const color = channels(value);
    let nearest = null;
    let nearest_distance = Infinity;

    for (let kelvin = TEMPERATURE_MIN; kelvin <= TEMPERATURE_MAX; kelvin += TEMPERATURE_STEP) {
        const distance = channels(kelvin_to_rgb(kelvin)).reduce((sum, channel, i) => sum + (channel - color[i]) ** 2, 0);

        if (distance < nearest_distance) {
            nearest = kelvin;
            nearest_distance = distance;
        }
    }

    // Close enough when no channel is more than a few steps off
    return nearest_distance <= 3 * 8 ** 2 ? nearest : null;
}

// A hue (0–360°) and saturation (0–1) at full brightness: a light's brightness
// is a control of its own
export function hs_to_rgb(hue, saturation) {
    const channel = (n) => {
        const k = (n + hue / 60) % 6;

        return 255 * (1 - saturation * Math.max(0, Math.min(k, 4 - k, 1)));
    };

    return to_int(channel(5), channel(3), channel(1));
}

export function rgb_to_hs(value) {
    const [red, green, blue] = channels(value).map((channel) => channel / 255);
    const max = Math.max(red, green, blue);
    const delta = max - Math.min(red, green, blue);

    let hue = 0;

    if (delta && max === red) {
        hue = ((green - blue) / delta) % 6;
    } else if (delta && max === green) {
        hue = (blue - red) / delta + 2;
    } else if (delta) {
        hue = (red - green) / delta + 4;
    }

    return {
        hue: (hue * 60 + 360) % 360,
        saturation: max ? delta / max : 0,
    };
}

// The hue each name goes up to
const HUE_NAMES = [
    [15, 'Red'],
    [45, 'Orange'],
    [70, 'Yellow'],
    [165, 'Green'],
    [195, 'Cyan'],
    [255, 'Blue'],
    [290, 'Purple'],
    [335, 'Pink'],
    [360, 'Red'],
];

const white_name = (kelvin) => {
    if (kelvin < 3500) {
        return 'Warm white';
    }

    return kelvin < 5000 ? 'Neutral white' : 'Cool white';
};

// What people call the colour, e.g. "Blue" or "Warm white · 2700 K"
export function color_name(value) {
    const kelvin = rgb_to_kelvin(value);

    if (kelvin !== null) {
        return `${white_name(kelvin)} · ${kelvin} K`;
    }

    const { hue, saturation } = rgb_to_hs(value);

    if (saturation < 0.15) {
        return 'White';
    }

    return HUE_NAMES.find(([limit]) => hue < limit)[1];
}
