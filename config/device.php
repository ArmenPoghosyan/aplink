<?php

use App\Helpers\Consts;

return [
	'types'	=> [
		Consts::DEVICE_TYPE_LIGHT	=> [
			'name'	=> 'Light',
			'group'	=> 'Lights',
			'icon'	=> 'sym_r_lightbulb',
			//* Colour family of the web interface: amber, green, violet, cyan, rose, blue, orange
			'tone'	=> 'amber',

			Consts::PROVIDER_GOOGLE	=> [
				'name'	=> 'action.devices.types.LIGHT',
			]
		],

		Consts::DEVICE_TYPE_SWITCH	=> [
			'name'	=> 'Switch',
			'group'	=> 'Switches',
			'icon'	=> 'sym_r_toggle_on',
			'tone'	=> 'green',

			Consts::PROVIDER_GOOGLE	=> [
				'name'	=> 'action.devices.types.SWITCH',
			]
		],

		Consts::DEVICE_TYPE_SENSOR	=> [
			'name'	=> 'Sensor',
			'group'	=> 'Sensors',
			'icon'	=> 'sym_r_sensors',
			'tone'	=> 'violet',

			Consts::PROVIDER_GOOGLE	=> [
				'name'	=> 'action.devices.types.SENSOR',
			]
		],
	],

	'abilities'	=> [
		Consts::ABILITY_ON_OFF	=> [
			'type'		=> 'boolean',
			'field'		=> 'on_off',

			//* How the web interface lets the user change it
			'control'	=> [
				'type'	=> 'toggle',
				'label'	=> 'Power',
			],

			'providers'	=> [
				Consts::PROVIDER_GOOGLE	=> [
					'trait'		=> 'action.devices.traits.OnOff',
					'state'		=> 'on',
					'command'	=> 'action.devices.commands.OnOff',
				]
			]
		],

		Consts::ABILITY_BRIGHTNESS	=> [
			'type'		=> 'integer',
			'field'		=> 'brightness',
			'min'		=> 0,
			'max'		=> 100,

			'control'	=> [
				'type'	=> 'slider',
				'label'	=> 'Brightness',
				'unit'	=> '%',
			],

			'providers'	=> [
				Consts::PROVIDER_GOOGLE	=> [
					'trait'		=> 'action.devices.traits.Brightness',
					'state'		=> 'brightness',
					'command'	=> 'action.devices.commands.BrightnessAbsolute',
				]
			]
		],

		Consts::ABILITY_COLOR	=> [
			'type'		=> 'integer',
			'field'		=> 'color',
			//* 0xRRGGBB
			'min'		=> 0,
			'max'		=> 0xFFFFFF,

			'control'	=> [
				'type'	=> 'color',
				'label'	=> 'Color',
			],

			'providers'	=> [
				Consts::PROVIDER_GOOGLE	=> [
					'trait'			=> 'action.devices.traits.ColorSetting',
					'state'			=> 'color.spectrumRgb',
					'command'		=> 'action.devices.commands.ColorAbsolute',
					//* Google spells it differently in commands than in states
					'param'			=> 'color.spectrumRGB',
					'attributes'	=> [
						'colorModel'	=> 'rgb',
					],
				]
			]
		]
	]
];
