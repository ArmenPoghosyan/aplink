<?php

use App\Helpers\Consts;
use App\Helpers\Modes;

return [
	//* The web interface's colour families (resources/css/app.scss), soft pastels to show a device in
	'tones'	=> ['amber', 'orange', 'rose', 'violet', 'blue', 'cyan', 'green', 'slate'],

	'types'	=> [
		Consts::DEVICE_TYPE_LIGHT	=> [
			'name'	=> 'Light',
			'group'	=> 'Lights',
			'icon'	=> 'sym_r_lightbulb',
			//* Colour family of the web interface: amber, green, violet, cyan, rose, blue, orange, slate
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
			'tone'	=> 'slate',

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
				//* At the bottom of the slider, as Google Home's
				'icon'	=> 'sym_r_light_mode',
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
					//* Google Home's presets (Candle Light, Warm White, ...) come as a color temperature
					//* in Kelvin instead: it is saved as the RGB color it looks like
					'temperature_param'	=> 'color.temperature',
					'attributes'	=> [
						'colorModel'			=> 'rgb',
						'colorTemperatureRange'	=> [
							'temperatureMinK'	=> 2000,
							'temperatureMaxK'	=> 9000,
						],
					],
				]
			]
		],

		//* Mode abilities: the setting of one mode (config/modes.php names them). Google takes
		//* them all as one Modes trait, each as a mode named after its field.
		Consts::ABILITY_SPEED_MODE	=> [
			'type'		=> 'integer',
			'field'		=> 'speed',

			//* Picks one of its settings (config/modes.php)
			'control'	=> [
				'type'		=> 'mode',
				'label'		=> 'Speed',
				'icon'		=> 'sym_r_speed',
				//* The speed of the light's effect: shown under the Effect, and only while one runs,
				//* as a solid light has no speed
				'follows'	=> 'effect',
			],

			'providers'	=> [
				Consts::PROVIDER_GOOGLE	=> [
					'trait'		=> 'action.devices.traits.Modes',
					'state'		=> 'currentModeSettings.speed',
					'command'	=> 'action.devices.commands.SetModes',
					'param'		=> 'updateModeSettings.speed',
					'mode'		=> [
						'synonyms'	=> ['speed'],
						'ordered'	=> true,
					],
				]
			]
		],

		Consts::ABILITY_EFFECT_MODE	=> [
			'type'		=> 'integer',
			'field'		=> 'effect',

			'control'	=> [
				'type'	=> 'mode',
				'label'	=> 'Effect',
				'icon'	=> 'sym_r_auto_awesome',
				//* The setting that shows the light's colour as it is: any other runs an effect
				'plain'	=> Modes::LIGHT_EFFECT_SOLID,
			],

			'providers'	=> [
				Consts::PROVIDER_GOOGLE	=> [
					'trait'		=> 'action.devices.traits.Modes',
					'state'		=> 'currentModeSettings.effect',
					'command'	=> 'action.devices.commands.SetModes',
					'param'		=> 'updateModeSettings.effect',
					'mode'		=> [
						'synonyms'	=> ['effect', 'light effect', 'animation', 'fx'],
						'ordered'	=> false,
					],
				]
			]
		],

		//* Sensor abilities: measured by the board, never set from here
		Consts::ABILITY_TEMPERATURE	=> [
			'type'		=> 'float',
			'field'		=> 'temperature',

			'control'	=> [
				'type'	=> 'reading',
				'label'	=> 'Temperature',
				'unit'	=> '°C',
				'icon'	=> 'sym_r_thermostat',
			],

			'providers'	=> [
				Consts::PROVIDER_GOOGLE	=> [
					'trait'			=> 'action.devices.traits.TemperatureControl',
					'state'			=> 'temperatureAmbientCelsius',
					'attributes'	=> [
						'queryOnlyTemperatureControl'	=> true,
						'temperatureUnitForUX'			=> 'C',
						//* Every reading must fall inside it
						'temperatureRange'				=> [
							'minThresholdCelsius'	=> -40,
							'maxThresholdCelsius'	=> 125,
						],
					],
				]
			]
		],

		Consts::ABILITY_HUMIDITY	=> [
			'type'		=> 'integer',
			'field'		=> 'humidity',

			'control'	=> [
				'type'	=> 'reading',
				'label'	=> 'Humidity',
				'unit'	=> '%',
				'icon'	=> 'sym_r_humidity_percentage',
			],

			'providers'	=> [
				Consts::PROVIDER_GOOGLE	=> [
					'trait'			=> 'action.devices.traits.HumiditySetting',
					'state'			=> 'humidityAmbientPercent',
					'attributes'	=> [
						'queryOnlyHumiditySetting'	=> true,
					],
				]
			]
		],
	]
];
