<?php

use App\Helpers\Consts;

return [
	'types'	=> [
		Consts::DEVICE_TYPE_LIGHT	=> [
			Consts::PROVIDER_GOOGLE	=> [
				'name'	=> 'action.devices.types.LIGHT',
			]
		],

		Consts::DEVICE_TYPE_SWITCH	=> [
			Consts::PROVIDER_GOOGLE	=> [
				'name'	=> 'action.devices.types.SWITCH',
			]
		],

		Consts::DEVICE_TYPE_SENSOR	=> [
			Consts::PROVIDER_GOOGLE	=> [
				'name'	=> 'action.devices.types.SENSOR',
			]
		],
	],

	'abilities'	=> [
		Consts::ABILITY_ON_OFF	=> [
			'type'		=> 'boolean',
			'field'		=> 'on_off',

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
