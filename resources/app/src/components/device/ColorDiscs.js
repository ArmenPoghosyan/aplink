// The discs a light's colour is picked on, drawn with SVG. They never change
// while a finger moves on them, so they're memoised and drawn once.
//
//   <HueDisc size={300} />         every colour: the hues round the edge, red at
//                                  the top, paler towards the white middle
//   <TemperatureDisc size={300} /> the whites, cool at the top, warm at the bottom
//   <HueRing size={64} />          just the hues, for the colour button
import { memo, useId } from 'react';
import Svg, { Circle, Defs, G, LinearGradient, Path, RadialGradient, Stop } from 'react-native-svg';
import { int_to_hex } from '@/lib/devices';
import { TEMPERATURE_MAX, TEMPERATURE_MIN, hs_to_rgb, kelvin_to_rgb } from '@/components/device/color';

// An id SVG takes in url(#…): letters, digits and underscores only
const svg_id = (id) => `g${id.replace(/[^a-zA-Z0-9_]/g, '')}`;

// How many wedges the hues are drawn in: enough that no step shows
const WEDGES = 180;
const WEDGE_DEGREES = 360 / WEDGES;

const RADIANS = Math.PI / 180;

// A point on a circle of `radius` round (radius, radius), `degrees` clockwise from the top
const on_circle = (radius, degrees) => ({
    x: radius + Math.sin(degrees * RADIANS) * radius,
    y: radius - Math.cos(degrees * RADIANS) * radius,
});

// One wedge from the middle, a little wider than its share so no seam shows between them
function wedge_path(radius, from) {
    const start = on_circle(radius, from);
    const end = on_circle(radius, from + WEDGE_DEGREES + 0.6);

    return `M${radius},${radius}L${start.x},${start.y}A${radius},${radius} 0 0 1 ${end.x},${end.y}Z`;
}

// The hues round the circle, each wedge in the hue at its middle
function HueWedges({ radius }) {
    return (
        <G>
            {Array.from({ length: WEDGES }, (_, index) => {
                const from = index * WEDGE_DEGREES;

                return <Path key={index} d={wedge_path(radius, from)} fill={int_to_hex(hs_to_rgb(from + WEDGE_DEGREES / 2, 1))} />;
            })}
        </G>
    );
}

// Every colour at full brightness. A white wash over the hues, solid in the
// middle and gone at the edge, gives each point the saturation of its distance
// from the middle, as the picker reads it.
export const HueDisc = memo(function HueDisc({ size, edge_color }) {
    const id = svg_id(useId());
    const radius = size / 2;

    return (
        <Svg width={size} height={size}>
            <Defs>
                <RadialGradient id={id} cx="50%" cy="50%" r="50%" fx="50%" fy="50%">
                    <Stop offset="0" stopColor="#ffffff" stopOpacity="1" />
                    <Stop offset="1" stopColor="#ffffff" stopOpacity="0" />
                </RadialGradient>
            </Defs>
            <HueWedges radius={radius} />
            <Circle cx={radius} cy={radius} r={radius} fill={`url(#${id})`} />
            <Circle cx={radius} cy={radius} r={radius - 0.5} fill="none" stroke={edge_color} strokeOpacity={0.1} />
        </Svg>
    );
});

// The temperature disc goes from cool at the top to warm at the bottom, spread
// evenly in mireds (a million over the kelvins): that's how far apart whites
// look, so the warm ones get more room than the cool ones that all look alike
const MIRED_TOP = 1e6 / TEMPERATURE_MAX;
const MIRED_BOTTOM = 1e6 / TEMPERATURE_MIN;

// The temperature at a height, from 0 at the top to 1 at the bottom
export const kelvin_at = (fraction) => 1e6 / (MIRED_TOP + fraction * (MIRED_BOTTOM - MIRED_TOP));

// Where a temperature is, from 0 at the top to 1 at the bottom
export const kelvin_height = (kelvin) => (1e6 / kelvin - MIRED_TOP) / (MIRED_BOTTOM - MIRED_TOP);

// Painted in the colours the light really shows at each height
const TEMPERATURE_STOPS = Array.from({ length: 9 }, (_, i) => ({
    offset: i / 8,
    color: int_to_hex(kelvin_to_rgb(kelvin_at(i / 8))),
}));

export const TemperatureDisc = memo(function TemperatureDisc({ size, edge_color }) {
    const id = svg_id(useId());
    const radius = size / 2;

    return (
        <Svg width={size} height={size}>
            <Defs>
                <LinearGradient id={id} x1="0" y1="0" x2="0" y2="1">
                    {TEMPERATURE_STOPS.map((stop) => (
                        <Stop key={stop.offset} offset={stop.offset} stopColor={stop.color} />
                    ))}
                </LinearGradient>
            </Defs>
            <Circle cx={radius} cy={radius} r={radius} fill={`url(#${id})`} />
            <Circle cx={radius} cy={radius} r={radius - 0.5} fill="none" stroke={edge_color} strokeOpacity={0.1} />
        </Svg>
    );
});

// The whole wheel's hues as a ring round the light's colour, on the colour button
export const HueRing = memo(function HueRing({ size }) {
    return (
        <Svg width={size} height={size}>
            <HueWedges radius={size / 2} />
        </Svg>
    );
});
