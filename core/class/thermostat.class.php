<?php

/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/* * ***************************Includes********************************* */
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

class thermostat extends eqLogic {
	/*     * *************************Attributs****************************** */

	/*     * ***********************Methode static*************************** */

	public static function pull($_options = null) {
		$thermostat = thermostat::byId($_options['thermostat_id']);
		if (!is_object($thermostat)) {
			$cron = cron::byClassAndFunction(__CLASS__, 'pull', $_options);
			if (is_object($cron)) {
				$cron->remove();
			}
			throw new Exception(__('Thermostat ID non trouvé', __FILE__) . ' : ' . $_options['thermostat_id'] . '. ' . __('Tâche supprimée', __FILE__));
		}
		if ($thermostat->getConfiguration('engine', 'temporal') != 'temporal') {
			$cron = cron::byClassAndFunction(__CLASS__, 'pull', $_options);
			if (is_object($cron)) {
				$cron->remove();
			}
			return;
		}
		if (isset($_options['stop']) && $_options['stop'] == 1) {
			$status = $thermostat->getCmd(null, 'status')->execCmd();
			if ($status == __('Suspendu', __FILE__)) {
				return;
			}
			$thermostat->stopThermostat();
			return;
		} elseif (isset($_options['smartThermostat']) && $_options['smartThermostat'] == 1) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Thermostat::pull => mode smart', __FILE__) . ' : ' . print_r($_options, true));
			$cron = cron::byClassAndFunction(__CLASS__, 'pull', $_options);
			if (is_object($cron)) {
				$cron->remove(false);
			}
			if (isset($_options['next']) && isset($_options['next']['calendar_id'])) {
				$calendar = calendar::byId($_options['next']['calendar_id']);
				if (is_object($calendar)) {
					$stateCalendar = $calendar->getCmd(null, 'state');
					if ($calendar->getIsEnable() == 0 || (is_object($stateCalendar) && $stateCalendar->execCmd() != 1)) {
						return;
					}
				}
			}
			if ($thermostat->getConfiguration('smart_start') == 1) {
				log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Next info', __FILE__) . ' : ' . print_r($_options['next'], true));
				$lockState = $thermostat->getCmd(null, 'lock_state');
				if (is_object($lockState) && $lockState->execCmd() == 1) {
					log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Thermostat verrouillé je ne fais rien', __FILE__));
				} else {
					// Recalcul de la puissance au moment de l'exécution pour vérifier que les conditions de démarrage sont toujours réunies
					// calculTemporalData() met à jour le cache temporal_threshold de la régulation : on le restaure après ce calcul ponctuel
					$temporalThreshold = $thermostat->getCache('temporal_threshold', 0);
					$temporal_data = $thermostat->calculTemporalData(floatval(jeedom::evaluateExpression($_options['next']['consigne'])), true);
					$thermostat->setCache('temporal_threshold', $temporalThreshold);
					if ($temporal_data['power'] < $thermostat->getConfiguration('minCycleDuration', 5)) {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Smartstart annulé au lancement car puissance insuffisante', __FILE__) . ' : ' . $temporal_data['power'] . ' < ' . $thermostat->getConfiguration('minCycleDuration', 5));
						return;
					}
					if ($_options['next']['type'] == 'thermostat') {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Type thermostat envoi de la consigne', __FILE__) . ' : ' . $_options['next']['consigne']);
						$cmd = $thermostat->getCmd(null, 'thermostat');
						$cmd->execCmd(array('slider' => $_options['next']['consigne']));
					} else if ($_options['next']['type'] == 'mode' && isset($_options['next']['cmd'])) {
						$mode = cmd::byId($_options['next']['cmd']);
						if (is_object($mode)) {
							log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Type mode envoi de la commande', __FILE__) . ' : ' . $_options['next']['cmd']);
							$mode->execCmd();
						}
					}
				}
			}
		} else {
			self::temporal($_options);
		}
	}

	public static function updatePerformance($_options) {
		if (date('Gi') > 2358 && date('Gi') < 1) {
			return;
		}
		$thermostat = thermostat::byId($_options['thermostat_id']);
		if (!is_object($thermostat)) {
			return;
		}
		$dju = $thermostat->calculDju(date('Y-m-d'));
		if ($dju === null) {
			return;
		}
		$cmd = $thermostat->getCmd('info', 'performance');
		if (!is_object($cmd)) {
			return;
		}
		$performance = round(jeedom::evaluateExpression($thermostat->getConfiguration('consumption')) / $dju, 2);
		if ($performance <= 0) {
			return;
		}
		$cmd->event($performance);
	}

	public static function hysteresis($_options) {
		$thermostat = thermostat::byId($_options['thermostat_id']);
		if (!is_object($thermostat) || $thermostat->getIsEnable() == 0) {
			return;
		}
		log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __("Lancement du calcul d'hystérésis", __FILE__));
		$status = $thermostat->getCmd(null, 'status')->execCmd();
		if ($status == __('Suspendu', __FILE__)) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Thermostat suspendu je ne fais rien', __FILE__));
			return;
		}
		if ($thermostat->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__)) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Thermostat arrêté je ne fais rien', __FILE__));
			if ($status != __('Arrêté', __FILE__)) {
				$thermostat->stopThermostat();
			}
			return;
		}
		$cmd = $thermostat->getCmd(null, 'temperature');
		$temp = $cmd->execCmd();
		$failures = $thermostat->checkSensorFailure($cmd, $temp, false);
		if (isset($failures['timeout']) || isset($failures['invalid_temperature'])) {
			return;
		}
		$consigne = $thermostat->getCmd(null, 'order')->execCmd();
		if (!is_numeric($consigne)) {
			log::add(__CLASS__, 'error', $thermostat->getHumanName() . ' ' . __("La consigne n'est pas un numérique, calcul annulé", __FILE__) . ' : ' . json_encode($consigne));
			return;
		}
		$consigne = floatval($consigne);
		$thermostat->getCmd(null, 'order')->addHistoryValue($consigne);
		$hysteresis_low = ($thermostat->getConfiguration('allow_mode', 'all') == 'heat' && $thermostat->getConfiguration('positiveHysteresis', 0) == 1) ? $consigne : $consigne - $thermostat->getConfiguration('hysteresis_threshold', 1);
		$hysteresis_hight = ($thermostat->getConfiguration('allow_mode', 'all') == 'cool' && $thermostat->getConfiguration('positiveHysteresis', 0) == 1) ? $consigne : $consigne + $thermostat->getConfiguration('hysteresis_threshold', 1);
		log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Calcul', __FILE__) . ' => ' . __('consigne', __FILE__) . ' : ' . $consigne . ' hysteresis_low : ' . $hysteresis_low . ' hysteresis_hight : ' . $hysteresis_hight . ' temp : ' . $temp . ' ' . __('état précédent', __FILE__) . ' : ' . $thermostat->getCache('lastState'));
		$action = 'none';
		if ($temp < $hysteresis_low) {
			$action = 'heat';
		}
		if ($temp > $hysteresis_hight) {
			$action = 'cool';
		}
		if ($action == 'heat' && $thermostat->getCache('lastState') == 'cool' && ($consigne - 2 * $thermostat->getConfiguration('hysteresis_threshold', 1)) < $temp) {
			$action = 'none';
		}
		if ($action == 'cool' && $thermostat->getCache('lastState') == 'heat' && ($consigne + 2 * $thermostat->getConfiguration('hysteresis_threshold', 1)) > $temp) {
			$action = 'none';
		}
		if ($status == __('Chauffage', __FILE__) && $temp > $hysteresis_hight) {
			$action = 'stop';
		}
		if ($status == __('Climatisation', __FILE__) && $temp < ($consigne - $thermostat->getConfiguration('hysteresis_threshold', 1))) {
			$action = 'stop';
		}
		if (($action == 'cool' || $action == 'heat') && $thermostat->getConfiguration('allow_mode', 'all') != 'all' && $thermostat->getConfiguration('allow_mode', 'all') != $action) {
			$action = 'none';
		}

		if ($action == 'heat') {
			if ($status != __('Chauffage', __FILE__)) {
				log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Je dois chauffer', __FILE__));
				$thermostat->heat();
			}
		} else if ($action == 'cool') {
			if ($status != __('Climatisation', __FILE__)) {
				log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Je dois refroidir', __FILE__));
				$thermostat->cool();
			}
		} else if ($action == 'stop') {
			if ($status != __('Arrêté', __FILE__)) {
				log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __("Je m'arrête", __FILE__));
				$thermostat->stopThermostat();
			}
		}
	}

	public static function temporal($_options) {
		$thermostat = thermostat::byId($_options['thermostat_id']);
		if (!is_object($thermostat) || $thermostat->getIsEnable() == 0) {
			return;
		}
		log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Début calcul temporel', __FILE__));
		$thermostat->reschedule(date('Y-m-d H:i:00', strtotime('+' . $thermostat->getConfiguration('cycle') . ' min ' . date('Y-m-d H:i:00'))));
		log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Reprogrammation automatique : ', __FILE__) . date('Y-m-d H:i:s', strtotime('+' . $thermostat->getConfiguration('cycle') . ' ' . __('minutes', __FILE__) . ' ' . date('Y-m-d H:i:00'))));
		$status = $thermostat->getCmd(null, 'status')->execCmd();
		if ($status == __('Suspendu', __FILE__)) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Thermostat suspendu', __FILE__));
			return;
		}
		if ($thermostat->getConfiguration('smart_start') == 1) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Programmation Smartstart', __FILE__));
			$thermostat->getNextState();
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Arrêt Smartstart', __FILE__));
		}
		$mode = $thermostat->getCmd(null, 'mode')->execCmd();
		if ($mode == 'Off') {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Thermostat sur off', __FILE__));
			if ($status != __('Arrêté', __FILE__)) {
				$thermostat->stopThermostat();
			}
			return;
		}
		$cmd = $thermostat->getCmd(null, 'temperature');
		$temp_in = $cmd->execCmd();
		$failures = $thermostat->checkSensorFailure($cmd, $temp_in, false);
		if (isset($failures['timeout']) || isset($failures['invalid_temperature'])) {
			return;
		}
		$temp_out = $thermostat->getCmd(null, 'temperature_outdoor')->execCmd();
		if (($temp_in < ($thermostat->getCache('lastOrder', 0) - $thermostat->getConfiguration('offsetHeatFaillure', 1)) && $temp_in < $thermostat->getCache('lastTempIn', 0) && $thermostat->getCache('lastState') == 'heat' && $thermostat->getConfiguration('coeff_indoor_heat_autolearn') > 25) ||
			($temp_in > ($thermostat->getCache('lastOrder', 0) + $thermostat->getConfiguration('offsetColdFaillure', 1)) && $temp_in > $thermostat->getCache('lastTempIn', 0) && $thermostat->getCache('lastState') == 'cool' && $thermostat->getConfiguration('coeff_indoor_cool_autolearn') > 25)
		) {
			$thermostat->setCache('nbConsecutiveFaillure', $thermostat->getCache('nbConsecutiveFaillure', 0) + 1);
			if ($thermostat->getCache('nbConsecutiveFaillure', 0) == 2) {
				log::add(__CLASS__, 'error', $thermostat->getHumanName() . ' ' . __('Attention une défaillance du chauffage est détectée', __FILE__));
				$thermostat->failureActuator();
			}
		} else {
			$thermostat->setCache('nbConsecutiveFaillure', 0);
		}
		if ($thermostat->getCache('nbConsecutiveFaillure', 0) < 3 && $thermostat->getConfiguration('autolearn') == 1 && strtotime($thermostat->getConfiguration('endDate')) < strtotime('now')) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Démarre auto-apprentissage', __FILE__));
			if ($thermostat->getCache('last_power', 0) < 100 && $thermostat->getCache('last_power', 0) > 0) {
				log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' Last power ok, check what I have to learn, last state : ' . $thermostat->getCache('lastState'));
				$learn_outdoor = false;
				if ($thermostat->getCache('lastState') == 'heat') {
					log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' Last state is heat');
					if ($temp_in > $thermostat->getCache('lastTempIn', 0) && $thermostat->getCache('lastOrder', 0) > $thermostat->getCache('lastTempIn', 0)) {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' Last temps in < at current temp in');
						$coeff_indoor_heat = $thermostat->getConfiguration('coeff_indoor_heat') * (($thermostat->getCache('lastOrder', 0) - $thermostat->getCache('lastTempIn', 0)) / ($temp_in - $thermostat->getCache('lastTempIn', 0)));
						$coeff_indoor_heat = ($thermostat->getConfiguration('coeff_indoor_heat') * $thermostat->getConfiguration('coeff_indoor_heat_autolearn') + $coeff_indoor_heat) / ($thermostat->getConfiguration('coeff_indoor_heat_autolearn') + 1);
						$thermostat->setConfiguration('coeff_indoor_heat_autolearn', min($thermostat->getConfiguration('coeff_indoor_heat_autolearn') + 1, 50));
						if ($coeff_indoor_heat < 0 || !is_numeric($coeff_indoor_heat)) {
							$coeff_indoor_heat = 0;
						}
						$thermostat->setConfiguration('coeff_indoor_heat', round($coeff_indoor_heat, 2));
						$thermostat->checkAndUpdateCmd('coeff_indoor_heat', round($coeff_indoor_heat, 2));
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' New coeff heat indoor : ' . $coeff_indoor_heat);
					} else if ($temp_out < $thermostat->getCache('lastOrder', 0)) {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' Learn outdoor heat');
						$coeff_in = $thermostat->getConfiguration('coeff_indoor_heat');
						$coeff_outdoor = $coeff_in * (($thermostat->getCache('lastOrder', 0) - $temp_in) / ($thermostat->getCache('lastOrder', 0) - $temp_out)) + $thermostat->getConfiguration('coeff_outdoor_heat');
						$coeff_outdoor = ($thermostat->getConfiguration('coeff_outdoor_heat') * $thermostat->getConfiguration('coeff_outdoor_heat_autolearn') + $coeff_outdoor) / ($thermostat->getConfiguration('coeff_outdoor_heat_autolearn') + 1);
						$thermostat->setConfiguration('coeff_outdoor_heat_autolearn', min($thermostat->getConfiguration('coeff_outdoor_heat_autolearn') + 1, 50));
						if ($coeff_outdoor < 0 || !is_numeric($coeff_outdoor)) {
							$coeff_outdoor = 0;
						}
						$thermostat->setConfiguration('coeff_outdoor_heat', round($coeff_outdoor, 2));
						$thermostat->checkAndUpdateCmd('coeff_outdoor_heat', round($coeff_outdoor, 2));
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' New coeff outdoor heat: ' . $coeff_outdoor);
					}
				}

				if ($thermostat->getCache('lastState') == 'cool') {
					log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' Last state is cool');
					if ($temp_in < $thermostat->getCache('lastTempIn', 0) && $thermostat->getCache('lastOrder', 0) < $thermostat->getCache('lastTempIn', 0)) {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' Last temps in > at current temp in');
						$coeff_indoor_cool = $thermostat->getConfiguration('coeff_indoor_cool') * (($thermostat->getCache('lastTempIn', 0) - $thermostat->getCache('lastOrder', 0)) / ($thermostat->getCache('lastTempIn', 0) - $temp_in));
						$coeff_indoor_cool = ($thermostat->getConfiguration('coeff_indoor_cool') * $thermostat->getConfiguration('coeff_indoor_cool_autolearn') + $coeff_indoor_cool) / ($thermostat->getConfiguration('coeff_indoor_cool_autolearn') + 1);
						$thermostat->setConfiguration('coeff_indoor_cool_autolearn', min($thermostat->getConfiguration('coeff_indoor_cool_autolearn') + 1, 50));
						if ($coeff_indoor_cool < 0 || !is_numeric($coeff_indoor_cool)) {
							$coeff_indoor_cool = 0;
						}
						$thermostat->setConfiguration('coeff_indoor_cool', round($coeff_indoor_cool, 2));
						$thermostat->checkAndUpdateCmd('coeff_indoor_cool', round($coeff_indoor_cool, 2));
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' New coeff cool indoor : ' . $coeff_indoor_cool);
					} else if ($temp_out > $thermostat->getCache('lastOrder', 0)) {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' Learn outdoor cool');
						$coeff_in = $thermostat->getConfiguration('coeff_indoor_cool');
						$coeff_outdoor = $coeff_in * (($thermostat->getCache('lastOrder', 0) - $temp_in) / ($thermostat->getCache('lastOrder', 0) - $temp_out)) + $thermostat->getConfiguration('coeff_outdoor_cool');
						$coeff_outdoor = ($thermostat->getConfiguration('coeff_outdoor_cool') * $thermostat->getConfiguration('coeff_outdoor_cool_autolearn') + $coeff_outdoor) / ($thermostat->getConfiguration('coeff_outdoor_cool_autolearn') + 1);
						$thermostat->setConfiguration('coeff_outdoor_cool_autolearn', min($thermostat->getConfiguration('coeff_outdoor_cool_autolearn') + 1, 50));
						if ($coeff_outdoor < 0 || !is_numeric($coeff_outdoor)) {
							$coeff_outdoor = 0;
						}
						$thermostat->setConfiguration('coeff_outdoor_cool', round($coeff_outdoor, 2));
						$thermostat->checkAndUpdateCmd('coeff_outdoor_cool', round($coeff_outdoor, 2));
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' New coeff outdoor cool : ' . $coeff_outdoor);
					}
				}
			}
		}
		$delta = $thermostat->getCache('deltaOrder', 0);
		if ($delta > 0) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Delta consigne > 0', __FILE__) . ' (' . $delta . '), ' . __('je lance le calcul avec consigne - delta/2', __FILE__));
			$delta = $delta / 2;
		}
		$consigne = $thermostat->getCmd(null, 'order')->execCmd();
		$temporal_data = $thermostat->calculTemporalData(floatval($consigne) - $delta);
		if ($temporal_data['power'] > 0 && $delta > 0) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Power > 0 et delta consigne > 0', __FILE__) . ' (' . $delta . '), ' . __('je relance le calcul avec consigne + delta/2', __FILE__));
			$temporal_data = $thermostat->calculTemporalData(floatval($consigne) + $delta);
		}
		$thermostat->setCache('last_power', $temporal_data['power']);
		$cycle = jeedom::evaluateExpression($thermostat->getConfiguration('cycle'));
		$duration = round(($temporal_data['power'] * $cycle) / 100);
		$thermostat->setCache('lastOrder', $consigne);
		$thermostat->setCache('lastTempIn', $temp_in);
		$thermostat->setCache('lastTempOut', $temp_out);
		$thermostat->setConfiguration('endDate', date('Y-m-d H:i:s', strtotime('+' . ceil($cycle * 0.9) . ' min ' . date('Y-m-d H:i:s'))));
		log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Durée du cycle', __FILE__) . '  : ' . $duration);
		if (($thermostat->getConfiguration('stove_boiler') == 0 && $temporal_data['power'] < $thermostat->getConfiguration('minCycleDuration', 5)) || (($thermostat->getCache('lastState') == 'heat' && $temporal_data['power'] < 1) || ($thermostat->getCache('lastState') != 'heat' && $temporal_data['power'] < $thermostat->getConfiguration('minCycleDuration', 5)))) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Durée du cycle trop courte, aucun lancement', __FILE__));
			$thermostat->setCache('lastState', 'stop');
			$thermostat->stopThermostat();
			$thermostat->save();
			return;
		}

		if ($duration > 0 && $duration < $cycle) {
			if ($thermostat->getConfiguration('stove_boiler') == 0) {
				$thermostat->reschedule(date('Y-m-d H:i:s', strtotime('+' . $duration . ' min ' . date('Y-m-d H:i:s'))), true);
			} else {
				$thermostat->reschedule(null, true);
			}
		}
		if ($duration >= $cycle) {
			$thermostat->reschedule(null, true);
		}

		if ($thermostat->getCache('lastState','none') == 'heat' && $temporal_data['direction'] < 0) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Je dois refroidir mais avant je chauffais, je stop tout avant', __FILE__));
			$thermostat->setCache('lastState', 'stop');
			$thermostat->stopThermostat();
			sleep(5);
		}else if ($thermostat->getCache('lastState','none') == 'cool' && $temporal_data['direction'] > 0) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Je dois chauffer mais avant je refroidissait, je stop tout avant', __FILE__));
			$thermostat->setCache('lastState', 'stop');
			$thermostat->stopThermostat();
			sleep(5);
		}
		$thermostat->save();
		if ($duration > 0) {
			if ($temporal_data['direction'] > 0) {
				if ($thermostat->heat()) {
					$thermostat->getCmd(null, 'power')->event(round($temporal_data['power']));
				}
			} else {
				if ($thermostat->cool()) {
					$thermostat->getCmd(null, 'power')->event(round($temporal_data['power']));
				}
			}
		}
	}

	public static function cron() {
		foreach (thermostat::byType('thermostat', true) as $thermostat) {
			if ($thermostat->getConfiguration('repeat_commande_cron') != '') {
				try {
					$c = new Cron\CronExpression(checkAndFixCron($thermostat->getConfiguration('repeat_commande_cron')), new Cron\FieldFactory);
					if ($c->isDue()) {
						switch ($thermostat->getCmd(null, 'status')->execCmd()) {
							case __('Chauffage', __FILE__):
								$thermostat->heat(true);
								break;
							case __('Arrêté', __FILE__):
								$thermostat->stopThermostat(true);
								break;
							case __('Climatisation', __FILE__):
								$thermostat->cool(true);
								break;
						}
					}
				} catch (\Throwable $e) {
					log::add(__CLASS__, 'error', $thermostat->getHumanName() . ' : ' . $e->getMessage());
				}
			}
			if (
				$thermostat->getConfiguration('window_alertIfOpenMoreThan') != ''
				&& $thermostat->getConfiguration('window_alertIfOpenMoreThan') > 0
				&& $thermostat->getCache('window::state::open', -1) != -1
				&& (strtotime('now') - $thermostat->getCache('window::state::open', -1)) > ($thermostat->getConfiguration('window_alertIfOpenMoreThan') * 60)
				&& $thermostat->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)
			) {
				if ($thermostat->getCache('alertSendForWindow', 0) != 1) {
					log::add(__CLASS__, 'error', $thermostat->getHumanName() . ' ' . __("Attention le thermostat est suspendu à cause d'une fenêtre ouverte depuis", __FILE__) . ' : ' .  ((strtotime('now') - $thermostat->getCache('window::state::open', -1)) / 60) . __('minutes', __FILE__));
					$thermostat->setCache('alertSendForWindow', 1);
				}
			} else {
				if ($thermostat->getCache('alertSendForWindow', 0) != 0) {
					$thermostat->setCache('alertSendForWindow', 0);
				}
			}
			if ($thermostat->getConfiguration('engine', 'temporal') == 'temporal' && date('i') % 10 == 0) {
				$cron = cron::byClassAndFunction(__CLASS__, 'pull', array('thermostat_id' => intval($thermostat->getId())));
				if (!is_object($cron)) {
					$thermostat->reschedule(date('Y-m-d H:i:s', strtotime('+2 min ' . date('Y-m-d H:i:s'))));
				} else {
					if ($cron->getState() != 'run') {
						try {
							$c = new Cron\CronExpression(checkAndFixCron($cron->getSchedule()), new Cron\FieldFactory);
							if (!$c->isDue()) {
								$c->getNextRunDate();
							}
						} catch (Exception $ex) {
							$thermostat->reschedule(date('Y-m-d H:i:s', strtotime('+2 min ' . date('Y-m-d H:i:s'))));
						}
					}
				}
			}
			if ($thermostat->getConfiguration('engine', 'temporal') == 'hysteresis' && $thermostat->getConfiguration('hysteresis_cron') != '') {
				try {
					$c = new Cron\CronExpression(checkAndFixCron($thermostat->getConfiguration('hysteresis_cron')), new Cron\FieldFactory);
					if ($c->isDue()) {
						$thermostat->getCmd(null, 'temperature')->event(jeedom::evaluateExpression($thermostat->getConfiguration('temperature_indoor')));
						thermostat::hysteresis(array('thermostat_id' => $thermostat->getId()));
					}
				} catch (\Throwable $e) {
					log::add(__CLASS__, 'error', $thermostat->getHumanName() . ' : ' . $e->getMessage());
				}
			}

			try {
				$thermostat->checkPresence();
			} catch (\Throwable $e) {
				log::add(__CLASS__, 'error', $thermostat->getHumanName() . ' : ' . $e->getMessage());
			}

			if (strtolower($thermostat->getCmd(null, 'mode')->execCmd()) == 'off') {
				continue;
			}
			$temperature = $thermostat->getCmd(null, 'temperature');
			$temp_in = $temperature->execCmd();
			$failures = $thermostat->checkSensorFailure($temperature, $temp_in);
			if (count($failures) == 0 && $thermostat->getCmd(null, 'status')->execCmd() == __('Défaillance sonde', __FILE__)) {
				try {
					$thermostat->sensorRecovered();
				} catch (\Throwable $e) {
					log::add(__CLASS__, 'error', $thermostat->getHumanName() . ' : ' . $e->getMessage());
				}
			}
		}
	}

	public static function start() {
		foreach (thermostat::byType('thermostat', true) as $thermostat) {
			if (strtolower($thermostat->getCmd(null, 'mode')->execCmd()) == 'off') {
				continue;
			}
			$thermostat->stopThermostat();
			if ($thermostat->getConfiguration('engine', 'temporal') == 'temporal') {
				thermostat::temporal(array('thermostat_id' => $thermostat->getId()));
			} else if ($thermostat->getConfiguration('engine', 'temporal') == 'hysteresis') {
				thermostat::hysteresis(array('thermostat_id' => $thermostat->getId()));
			}
		}
	}

	public static function window($_option) {
		$thermostat = thermostat::byId($_option['thermostat_id']);
		if (is_object($thermostat) && $thermostat->getIsEnable() == 1) {
			log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __("Détection d'un changement sur une fenêtre", __FILE__));
			$windows = $thermostat->getConfiguration('window');
			foreach ($windows as $window) {
				if ('#' . $_option['event_id'] . '#' == $window['cmd']) {
					if (isset($window['invert']) && $window['invert'] == 1) {
						$_option['value'] = ($_option['value'] == 0) ? 1 : 0;
					}
					log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Fenêtre trouvée', __FILE__) . ' : ' . cmd::byString($window['cmd'])->getHumanName() . ' - ' . __('valeur', __FILE__) . ' : ' . $_option['value']);
					if ($_option['value'] == 0) {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Fenêtre fermée', __FILE__));
						$thermostat->windowClose($window);
					} else {
						log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __('Fenêtre ouverte', __FILE__));
						$thermostat->windowOpen($window);
					}
				}
			}
		}
	}

	public static function presence($_option) {
		$thermostat = thermostat::byId($_option['thermostat_id']);
		if (!is_object($thermostat) || $thermostat->getIsEnable() != 1) {
			return;
		}
		log::add(__CLASS__, 'debug', $thermostat->getHumanName() . ' ' . __("Détection d'un changement sur une présence", __FILE__) . ' : #' . $_option['event_id'] . '# => ' . $_option['value']);
		$thermostat->checkPresence();
	}

	public static function deadCmd() {
		$return = array();
		foreach (eqLogic::byType('thermostat') as $thermostat) {
			$thermostat_json = json_encode(utils::o2a($thermostat));
			preg_match_all("/#([0-9]*)#/", $thermostat_json, $matches);
			foreach ($matches[1] as $cmd_id) {
				if (is_numeric($cmd_id)) {
					if (!cmd::byId(str_replace('#', '', $cmd_id))) {
						$return[] = array('detail' => 'Thermostat ' . $thermostat->getHumanName(), 'help' => 'Action', 'who' => '#' . $cmd_id . '#');
					}
				}
			}
		}
		return $return;
	}

	/*     * *********************Methode d'instance************************* */

	public function windowClose($_window) {
		if ($this->getCache('window::state::' . str_replace('#', '', $_window['cmd']), 0) != 1) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowClose] ' . __("Je n'ai jamais vu cette fenêtre ouverte, je ne fais rien", __FILE__));
			return;
		}
		$this->setCache('window::state::' . str_replace('#', '', $_window['cmd']), 0);
		log::add(__CLASS__, 'debug', $this->getHumanName() . '[windowClose] => ' . json_encode($_window));
		if ($this->getCmd(null, 'status')->execCmd() != __('Suspendu', __FILE__)) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowClose] ' . __('Thermostat non suspendu je ne fais rien', __FILE__));
			return;
		}
		$this->setCache('window::close::' . str_replace('#', '', $_window['cmd']) . '::datetime', date('Y-m-d H:i:s'));
		$restartTime = (isset($_window['restartTime']) && $_window['restartTime'] != '') ? $_window['restartTime'] * 60 : 0;
		if (is_numeric($restartTime) && $restartTime > 0) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowClose] ' . __('Pause de', __FILE__) . ' ' . $restartTime . 's');
			sleep($restartTime);
		}
		$windows = $this->getConfiguration('window');
		foreach ($windows as $window) {
			$cmd = cmd::byId(str_replace('#', '', $window['cmd']));
			if (!is_object($cmd)) {
				continue;
			}
			$value = $cmd->execCmd();
			if (isset($window['invert']) && $window['invert'] == 1) {
				$value = ($value == 0) ? 1 : 0;
			}
			if ($value == 1) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowClose] ' . __('Fenêtre ouverte, je ne fais rien', __FILE__) . ' : ' . $window['cmd']);
				return;
			}
			$restartTime = (isset($window['restartTime']) && $window['restartTime'] != '') ? $window['restartTime'] * 60 : 0;
			if ((strtotime($this->getCache('window::close::' . $cmd->getId() . '::datetime')) + $restartTime - 1) > strtotime('now')) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowClose] ' . __('Fenêtre fermée depuis trop peu de temps, je ne fais rien', __FILE__) . ' : ' . $window['cmd'] . ' => ' . $this->getCache('window::close::' . $cmd->getId() . '::datetime') . '+' . $restartTime . 's');
				return;
			}
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowClose] ' . __('Toutes les fenêtres sont fermées, je relance le chauffage', __FILE__));
		$this->getCmd(null, 'status')->event(__('Calcul', __FILE__));
		$this->setCache('window::state::open', -1);
		if ($this->getConfiguration('engine', 'temporal') == 'temporal') {
			thermostat::temporal(array('thermostat_id' => $this->getId()));
		} else if ($this->getConfiguration('engine', 'temporal') == 'hysteresis') {
			thermostat::hysteresis(array('thermostat_id' => $this->getId()));
		}
	}

	public function windowOpen($_window) {
		log::add(__CLASS__, 'debug', $this->getHumanName() . '[windowOpen] => ' . json_encode($_window));
		$this->setCache('window::state::' . str_replace('#', '', $_window['cmd']), 1);
		if ($this->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__) || $this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowOpen] ' . __('Thermostat arreté ou suspendu je ne fais rien', __FILE__));
			return;
		}
		$startime = strtotime('now');
		$cmd = cmd::byId(str_replace('#', '', $_window['cmd']));
		if (!is_object($cmd)) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowOpen] ' . __('Commande introuvable je ne fais rien', __FILE__));
			return;
		}
		$stopTime = (isset($_window['stopTime']) && $_window['stopTime'] != '') ? $_window['stopTime'] : 0;
		if (is_numeric($stopTime) && $stopTime > 0) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowOpen] ' . __('Pause de', __FILE__) . ' ' . $stopTime . ' ' . __('minutes', __FILE__));
			sleep($stopTime * 60);
		}
		$value = $cmd->execCmd();
		if (isset($_window['invert']) && $_window['invert'] == 1) {
			$value = ($value == 0) ? 1 : 0;
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowOpen] ' . __('Valeur commande', __FILE__) . ' : ' . $value . __(' en date du : ', __FILE__) . $cmd->getValueDate());
		if ($value != 1) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowOpen] ' . __("L'ouvrant n'est plus ouvert, je ne fais rien", __FILE__));
			return true;
		}
		if (strtotime($cmd->getValueDate()) > ($startime + 5)) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowOpen] ' . __("L'ouvrant à été refermé pendant la pause, je ne fais rien, refermé à", __FILE__) . ' ' . $cmd->getValueDate());
			return true;
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' [windowOpen] ' . __('Arrêt du thermostat', __FILE__));
		$this->getCmd(null, 'status')->event(__('Suspendu', __FILE__));
		$this->stopThermostat(false, true);
		$this->setCache('window::state::open', strtotime('now'));
		return true;
	}

	/**
	 * Détection de présence : la pièce est occupée si au moins un détecteur indique une présence, vide si tous indiquent une absence.
	 * Appelée à chaque changement d'un détecteur (listener) et chaque minute par le cron, qui applique les délais sans processus en attente.
	 * Après presence_absenceTime minutes sans présence : mémorise le mode et la consigne puis applique presence_absentMode.
	 * Après presence_presenceTime minutes de présence : applique presence_presenceMode, ou restaure le mode (ou la consigne manuelle) d'avant,
	 * sauf si le mode a été changé pendant l'absence (manuel, scénario, agenda) : ce changement est conservé.
	 */
	public function checkPresence() {
		$detectors = $this->getConfiguration('presence');
		if (!is_array($detectors) || count($detectors) == 0 || $this->getConfiguration('presence_absentMode', '') === '') {
			return;
		}
		$present = null;
		foreach ($detectors as $detector) {
			if (!isset($detector['cmd']) || trim($detector['cmd']) == '') {
				continue;
			}
			$cmd = cmd::byId(str_replace('#', '', $detector['cmd']));
			if (!is_object($cmd)) {
				continue;
			}
			$value = ($cmd->execCmd() == 1) ? 1 : 0;
			if (isset($detector['invert']) && $detector['invert'] == 1) {
				$value = 1 - $value;
			}
			$present = ($present === 1 || $value === 1) ? 1 : 0;
		}
		if ($present === null) {
			return;
		}
		$now = strtotime('now');
		if ((string) $this->getCache('presence::state', '') !== (string) $present) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' [presence] ' . ($present == 1 ? __('Présence détectée', __FILE__) : __('Plus aucune présence détectée', __FILE__)));
			$this->setCache('presence::state', $present);
			$this->setCache('presence::since', $now);
		}
		$elapsed = $now - intval($this->getCache('presence::since', $now));
		$applied = ($this->getCache('presence::applied', '') == 'absent');
		if ($present == 0 && !$applied) {
			if ($elapsed >= 60 * $this->presenceDelay('presence_absenceTime')) {
				$this->applyAbsence();
			}
		} else if ($present == 1 && $applied) {
			if ($elapsed >= 60 * $this->presenceDelay('presence_presenceTime')) {
				$this->applyPresence();
			}
		}
	}

	private function presenceDelay($_key) {
		$delay = $this->getConfiguration($_key, 0);
		return (is_numeric($delay) && $delay > 0) ? floatval($delay) : 0;
	}

	private function presenceLocked() {
		$lockState = $this->getCmd(null, 'lock_state');
		return (is_object($lockState) && $lockState->execCmd() == 1);
	}

	private function modeExists($_name) {
		foreach ($this->getConfiguration('existingMode', array()) as $existingMode) {
			if (isset($existingMode['name']) && $existingMode['name'] == $_name) {
				return true;
			}
		}
		return false;
	}

	private function applyAbsence() {
		$absentMode = $this->getConfiguration('presence_absentMode', '');
		$mode = $this->getCmd(null, 'mode')->execCmd();
		if ($mode == __('Off', __FILE__)) {
			return;
		}
		if ($this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
			return;
		}
		if ($this->presenceLocked()) {
			return;
		}
		if ($absentMode != 'off' && !$this->modeExists($absentMode)) {
			if ($this->getCache('presence::missingMode', '') != $absentMode) {
				log::add(__CLASS__, 'warning', $this->getHumanName() . ' [presence] ' . __("Le mode d'absence n'existe plus", __FILE__) . ' : ' . $absentMode);
				$this->setCache('presence::missingMode', $absentMode);
			}
			return;
		}
		log::add(__CLASS__, 'info', $this->getHumanName() . ' [presence] ' . __('Pièce vide, passage en mode', __FILE__) . ' ' . ($absentMode == 'off' ? __('Off', __FILE__) : $absentMode) . ' (' . __('mode précédent', __FILE__) . ' : ' . $mode . ')');
		$this->setCache('presence::applied', 'absent');
		$this->setCache('presence::previousMode', $mode);
		$this->setCache('presence::previousOrder', $this->getCmd(null, 'order')->execCmd());
		if ($absentMode == 'off') {
			$this->getCmd(null, 'off')->execCmd();
		} else {
			$this->executeMode($absentMode);
		}
		$this->setCache('presence::appliedMode', $this->getCmd(null, 'mode')->execCmd());
	}

	private function applyPresence() {
		if ($this->presenceLocked()) {
			return;
		}
		$this->setCache('presence::applied', '');
		$mode = $this->getCmd(null, 'mode')->execCmd();
		if ($mode != $this->getCache('presence::appliedMode', '')) {
			log::add(__CLASS__, 'info', $this->getHumanName() . ' [presence] ' . __('Présence de retour, mode changé pendant l\'absence, je le conserve', __FILE__) . ' : ' . $mode);
			return;
		}
		$presenceMode = $this->getConfiguration('presence_presenceMode', '');
		if ($presenceMode != '') {
			if (!$this->modeExists($presenceMode)) {
				log::add(__CLASS__, 'warning', $this->getHumanName() . ' [presence] ' . __("Le mode de retour n'existe plus", __FILE__) . ' : ' . $presenceMode);
				return;
			}
			log::add(__CLASS__, 'info', $this->getHumanName() . ' [presence] ' . __('Présence de retour, passage en mode', __FILE__) . ' ' . $presenceMode);
			$this->executeMode($presenceMode);
			return;
		}
		$previousMode = (string) $this->getCache('presence::previousMode', '');
		if ($this->modeExists($previousMode)) {
			log::add(__CLASS__, 'info', $this->getHumanName() . ' [presence] ' . __('Présence de retour, retour au mode', __FILE__) . ' ' . $previousMode);
			$this->executeMode($previousMode);
			return;
		}
		$previousOrder = $this->getCache('presence::previousOrder', '');
		if (!is_numeric($previousOrder)) {
			return;
		}
		log::add(__CLASS__, 'info', $this->getHumanName() . ' [presence] ' . __('Présence de retour, retour à la consigne', __FILE__) . ' ' . $previousOrder);
		$this->getCmd(null, 'order')->event($previousOrder);
		$this->getCmd(null, 'mode')->event(__('Aucun', __FILE__));
		if ($this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
			return;
		}
		$this->orderChange();
		if ($this->getConfiguration('engine', 'temporal') == 'temporal') {
			thermostat::temporal(array('thermostat_id' => $this->getId()));
		} else if ($this->getConfiguration('engine', 'temporal') == 'hysteresis') {
			thermostat::hysteresis(array('thermostat_id' => $this->getId()));
		}
	}

	public function reschedule($_next = null, $_stop = false, $_smartThermostat = false) {
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' Reschedule, next : '.json_encode($_next).', stop : '.$_stop.', smartThermostat : '.json_encode($_smartThermostat));
		$options = array('thermostat_id' => intval($this->getId()));
		if ($_stop) {
			$options['stop'] = intval(1);
		}
		if ($_smartThermostat !== false) {
			$crons = cron::searchClassAndFunction('thermostat', 'pull', '{"thermostat_id":' . intval($this->getId()) . ',%"smartThermostat":1');
			if (is_array($crons) && count($crons)) {
				foreach ($crons as $cron) {
					$cron->remove(false);
				}
			}
			$options['smartThermostat'] = intval(1);
			$options['next'] = $_smartThermostat;
		}
		if($_next == null){
			if ($_stop) {
				$crons = cron::searchClassAndFunction(__CLASS__, 'pull', json_encode($options, JSON_UNESCAPED_UNICODE));
				if (is_array($crons)) {
					foreach ($crons as $cron) {
						$cron->remove(false);
					}
				}
			}
			return;
		}
		$crons = cron::searchClassAndFunction(__CLASS__, 'pull', json_encode($options, JSON_UNESCAPED_UNICODE));
		if (is_array($crons) && count($crons)) {
			foreach ($crons as $cron) {
				$cron->remove(false);
			}
		}
		$cron = new cron();
		$cron->setClass('thermostat');
		$cron->setFunction('pull');
		$cron->setOption($options);
		$_next = strtotime($_next);
		$cron->setTimeout($this->getConfiguration('cycle') + 10);
		$cron->setSchedule(cron::convertDateToCron($_next));
		$cron->setOnce(1);
		$cron->save();
		if (!$_stop) {
        		$lastReschedule = $this->getCmd(null, 'lastReschedule');
        		if (is_object($lastReschedule)) {
            			$lastReschedule->event(date('Y-m-d H:i:s', $_next));
        		}
   	 	}
	}

	public function calculTemporalData($_consigne, $_allowOverfull = false) {
		$temp_out = $this->getCmd(null, 'temperature_outdoor')->execCmd();
		$temp_in = $this->getCmd(null, 'temperature')->execCmd();
		if (!is_numeric($temp_out)) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Attention température extérieure erronée', __FILE__) . ' : ' . $temp_out);
			$temp_out = $_consigne;
		}

		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Température intérieure', __FILE__) . ' : ' . $temp_in . ' - ' . __('Température extérieure', __FILE__) . ' : ' . $temp_out . ' - ' . __('Consigne', __FILE__) . ' : ' . $_consigne);
		$diff_in = $_consigne - $temp_in;
		$diff_out = $_consigne - $temp_out;
		$direction = ($_consigne > $temp_in) ? +1 : -1;
		if ($direction < 0 && (($temp_in < ($_consigne + 0.5) && $this->getCache('lastState') == 'heat') || ($_consigne - $temp_out) > $this->getConfiguration('direction::delta::heat', 0))) {
			$direction = +1;
		}
		if ($direction > 0 && (($temp_in > ($_consigne - 0.5) && $this->getCache('lastState') == 'cool') || ($_consigne - $temp_out) < $this->getConfiguration('direction::delta::cool', 0))) {
			$direction = -1;
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Direction', __FILE__) . ' : ' . $direction);
		if ($temp_in >= ($_consigne + 1.5) && $direction == 1) {
			if ($this->getCache('temporal_threshold', 0) == 0) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('La température est supérieure à la consigne de plus de 1.5°C, je ne fais rien', __FILE__));
			}
			$this->setCache('temporal_threshold', 1);
			return array('power' => 0, 'direction' => $direction);
		}
		if ($temp_in <= ($_consigne - 1.5) && $direction == -1) {
			if ($this->getCache('temporal_threshold', 0) == 0) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('La température est inférieure à la consigne de plus de 1.5°C, je ne fais rien', __FILE__));
			}
			$this->setCache('temporal_threshold', 1);
			return array('power' => 0, 'direction' => $direction);
		}
		$this->setCache('temporal_threshold', 0);
		$coeff_out = ($direction > 0) ? $this->getConfiguration('coeff_outdoor_heat') : $this->getConfiguration('coeff_outdoor_cool');
		$coeff_in = ($direction > 0) ? $this->getConfiguration('coeff_indoor_heat') : $this->getConfiguration('coeff_indoor_cool');
		$offset = ($direction > 0) ? $this->getConfiguration('offset_heat') : $this->getConfiguration('offset_cool');
		$power = ($direction * $diff_in * $coeff_in) + ($direction * $diff_out * $coeff_out) + $offset;
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' Power calcul : (' . $diff_in . ' * ' . $coeff_in . ') + (' . $diff_out . ' * ' . $coeff_out . ') + ' . $offset . ' = ' . $power);

		if (!$_allowOverfull && $this->getConfiguration('offset_nextFullCyle') != '' && $this->getConfiguration('offset_nextFullCyle') > 0 && $this->getCache('last_power', 0) >= $this->getConfiguration('threshold_heathot', 100)) {
			if ($this->getCache('last_power', 0) >= 100) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Cycle précédent à 100%, applique offset', __FILE__) . ' : ' . $this->getConfiguration('offset_nextFullCyle') . '%');
				$power -= $this->getConfiguration('offset_nextFullCyle');
			} else {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Cycle précédent à', __FILE__) . ' ' . $this->getCache('last_power', 0) . '%, ' . __('applique offset', __FILE__) . ' : ' . $this->getConfiguration('offset_nextFullCyle') . '%');
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Puissance de chauffe du cycle', __FILE__) . ' : ' . $power . '% - ' . $this->getConfiguration('offset_nextFullCyle') . '% + ' . (100 - $this->getCache('last_power', 0)) . '%');
				$power -= $this->getConfiguration('offset_nextFullCyle') - (100 - $this->getCache('last_power', 0));
			}
		}
		if ($power > 100 && !$_allowOverfull) {
			$power = 100;
		}
		if ($power < 0) {
			$power = 0;
		}
		return array('power' => $power, 'direction' => $direction);
	}

	public function getNextState() {
		if ($this->getConfiguration('engine', 'temporal') != 'temporal') {
			return '';
		}
		try {
			$plugin = plugin::byId('calendar');
			if (!is_object($plugin) || $plugin->isActive() != 1) {
				return '';
			}
		} catch (Exception $ex) {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Plugin agenda non détecté', __FILE__));
			return '';
		}
		if (!class_exists('calendar_event')) {
			return '';
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Plugin agenda détecté', __FILE__));

		$thermostat = $this->getCmd(null, 'thermostat');
		$next = null;
		foreach ($this->getCmd(null, 'modeAction', null, true) as $mode) {
			if(!is_object($mode)){
				continue;
			}
			$events = calendar_event::searchByCmd($mode->getId());
			if (is_array($events) && count($events) > 0) {
				foreach ($events as $event) {
					$position = null;
					$calendar = $event->getEqLogic();
					$stateCalendar = $calendar->getCmd(null, 'state');
					if ($calendar->getIsEnable() == 0 || (is_object($stateCalendar) && $stateCalendar->execCmd() != 1)) {
						continue;
					}
					foreach ($event->getCmd_param('start') as $action) {
						if ($action['cmd'] == '#' . $mode->getId() . '#') {
							$position = 'start';
						}
					}
					foreach ($event->getCmd_param('end') as $action) {
						if ($action['cmd'] == '#' . $mode->getId() . '#') {
							if ($position == 'start') {
								$position = null;
							} else {
								$position = 'end';
							}
						}
					}
					$nextOccurence = $event->nextOccurrence($position, true);
					if (isset($nextOccurence['date']) && $nextOccurence['date'] != '' && ($next == null || (strtotime($next['date']) > strtotime($nextOccurence['date']) && strtotime($nextOccurence['date']) > (strtotime('now') + 120)))) {
						$consigne = null;
						foreach ($this->getConfiguration('existingMode') as $existingMode) {
							if ($mode->getName() == $existingMode['name']) {
								foreach ($existingMode['actions'] as $action) {
									if ('#' . $thermostat->getId() . '#' == $action['cmd']) {
										$consigne = $action['options']['slider'];
									}
								}
							}
						}
						if ($consigne !== null) {
							$next = array(
								'date' => $nextOccurence['date'],
								'event' => $event,
								'consigne' => $consigne,
								'calendar_id' => $calendar->getId(),
								'cmd' => $mode->getId(),
								'type' => 'mode',
							);
						}
					}
				}
			}
		}
		$events = calendar_event::searchByCmd($thermostat->getId());
		if (is_array($events) && count($events) > 0) {
			foreach ($events as $event) {
				$position = null;
				$options = array();
				$calendar = $event->getEqLogic();
				$stateCalendar = $calendar->getCmd(null, 'state');
				if ($calendar->getIsEnable() == 0 || (is_object($stateCalendar) && $stateCalendar->execCmd() != 1)) {
					continue;
				}
				foreach ($event->getCmd_param('start') as $action) {
					if ($action['cmd'] == '#' . $thermostat->getId() . '#') {
						$position = 'start';
						$options = $action['options'];
					}
				}
				foreach ($event->getCmd_param('end') as $action) {
					if ($action['cmd'] == '#' . $thermostat->getId() . '#') {
						if ($position == 'start') {
							$position = null;
						} else {
							$position = 'end';
							$options = $action['options'];
						}
					}
				}
				$nextOccurence = $event->nextOccurrence($position, true);
				if (isset($nextOccurence['date']) && $nextOccurence['date'] != '' && ($next == null || (strtotime($next['date']) > strtotime($nextOccurence['date']) && strtotime($nextOccurence['date']) > (strtotime('now') + 120)))) {
					$next = array(
						'date' => $nextOccurence['date'],
						'event' => $event,
						'calendar_id' => $calendar->getId(),
						'consigne' => $options['slider'],
						'type' => 'thermostat',
					);
				}
			}
		}
		if ($next == null || $next['date'] == '') {
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Smartstart : aucun événement trouvé', __FILE__));
			return '';
		}
		$cycle = jeedom::evaluateExpression($this->getConfiguration('cycle'));
		if ($next['date'] != '' && strtotime($next['date']) > strtotime(date('Y-m-d H:i:s'))) {
			$temporal_data = $this->calculTemporalData(floatval(jeedom::evaluateExpression($next['consigne'])), true);
			if ($temporal_data['power'] < 0) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Smartstart non pris en compte car power < 0 ', __FILE__) . ' ' . $temporal_data['power']);
				return;
			}
			if ($temporal_data['power'] < $this->getConfiguration('minCycleDuration', 5)) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Smartstart non pris en compte car power < ', __FILE__) . $temporal_data['power'].' < ' . $this->getConfiguration('minCycleDuration', 5));
				return;
			}
			$duration = round(($temporal_data['power'] * $cycle) / 100);
			if ($duration < 5) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Smartstart non pris en compte car la durée', __FILE__) . ' ' . $duration);
				return '';
			}
			$next['schedule'] = date('Y-m-d H:i:s', strtotime('-' . $duration . ' min ' . $next['date']));
			log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Durée Smartstart', __FILE__) . ' : ' . $duration . ' ' . __('à', __FILE__) . ' ' . $next['date'] . ' ' . __('programmation', __FILE__) . ' : ' . $next['schedule']);
			if (strtotime($next['schedule']) > (strtotime('now') + 120)) {
				log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Prochain Smartstart', __FILE__) . ' : ' . $next['schedule']);
				$this->reschedule($next['schedule'], false, $next);
			}
		}
	}

	public function preRemove() {
		$cron = cron::byClassAndFunction(__CLASS__, 'pull', array('thermostat_id' => intval($this->getId())));
		if (is_object($cron)) {
			$cron->remove();
		}
		$cron = cron::byClassAndFunction(__CLASS__, 'pull', array('thermostat_id' => intval($this->getId()), 'stop' => intval(1)));
		if (is_object($cron)) {
			$cron->remove();
		}
		$listener = listener::byClassAndFunction(__CLASS__, 'window', array('thermostat_id' => intval($this->getId())));
		if (is_object($listener)) {
			$listener->remove();
		}
		$listener = listener::byClassAndFunction(__CLASS__, 'presence', array('thermostat_id' => intval($this->getId())));
		if (is_object($listener)) {
			$listener->remove();
		}		
		$listener = listener::byClassAndFunction(__CLASS__, 'hysteresis', array('thermostat_id' => intval($this->getId())));
		if (is_object($listener)) {
			$listener->remove();
		}
		$listener = listener::byClassAndFunction(__CLASS__, 'updatePerformance', array('thermostat_id' => intval($this->getId())));
		if (is_object($listener)) {
			$listener->remove();
		}
	}

	public function preSave() {
		if ($this->getConfiguration('order_max') === '') {
			$this->setConfiguration('order_max', 28);
		}
		if ($this->getConfiguration('order_min') === '') {
			$this->setConfiguration('order_min', 15);
		}
		if ($this->getConfiguration('order_min') > $this->getConfiguration('order_max')) {
			throw new Exception(__('La température de consigne minimale ne peut être supérieure à la consigne maximale', __FILE__));
		}
		if ($this->getConfiguration('coeff_indoor_heat') === '') {
			$this->setConfiguration('coeff_indoor_heat', 10);
		}
		if ($this->getConfiguration('coeff_indoor_cool') === '') {
			$this->setConfiguration('coeff_indoor_cool', 10);
		}
		if ($this->getConfiguration('coeff_outdoor_heat') === '') {
			$this->setConfiguration('coeff_outdoor_heat', 2);
		}
		if ($this->getConfiguration('coeff_outdoor_cool') === '') {
			$this->setConfiguration('coeff_outdoor_cool', 2);
		}
		if ($this->getConfiguration('minCycleDuration') === '') {
			$this->setConfiguration('minCycleDuration', 5);
		}
		if ($this->getConfiguration('offset_heat') === '') {
			$this->setConfiguration('offset_heat', 0);
		}
		if ($this->getConfiguration('offset_cool') === '') {
			$this->setConfiguration('offset_cool', 0);
		}
		if ($this->getConfiguration('minCycleDuration') < 0 || $this->getConfiguration('minCycleDuration') > 90) {
			throw new Exception(__('Le temps de chauffe minimal doit être compris entre 0% et 90%', __FILE__));
		}
		if ($this->getConfiguration('cycle') === '') {
			$this->setConfiguration('cycle', 59);
		}
		if ($this->getConfiguration('smart_start') === '') {
			$this->setConfiguration('smart_start', 1);
		}
		if ($this->getConfiguration('cycle') < 15) {
			throw new Exception(__('Le temps de cycle doit être supérieur à 15 minutes', __FILE__));
		}
		if ($this->getConfiguration('autolearn') === '') {
			$this->setConfiguration('autolearn', 1);
		}
		if ($this->getConfiguration('coeff_indoor_cool') === '') {
			$this->setConfiguration('coeff_indoor_cool', 0);
		}
		if ($this->getConfiguration('coeff_indoor_cool_autolearn') === '' || $this->getConfiguration('coeff_indoor_cool_autolearn') < 1) {
			$this->setConfiguration('coeff_indoor_cool_autolearn', 1);
		}
		if ($this->getConfiguration('coeff_indoor_heat_autolearn') === '' || $this->getConfiguration('coeff_indoor_heat_autolearn') < 1) {
			$this->setConfiguration('coeff_indoor_heat_autolearn', 1);
		}
		if ($this->getConfiguration('coeff_outdoor_heat_autolearn') === '' || $this->getConfiguration('coeff_outdoor_heat_autolearn') < 1) {
			$this->setConfiguration('coeff_outdoor_heat_autolearn', 0);
		}
		if ($this->getConfiguration('coeff_outdoor_cool_autolearn') === '' || $this->getConfiguration('coeff_outdoor_cool_autolearn') < 1) {
			$this->setConfiguration('coeff_outdoor_cool_autolearn', 0);
		}
		if ($this->getConfiguration('engine') == 'hysteresis') {
			$this->setConfiguration('hysteresis_threshold', str_replace(',', '.', $this->getConfiguration('hysteresis_threshold', 1)));
		}
		if (is_array($this->getConfiguration('existingMode'))) {
			foreach ($this->getConfiguration('existingMode') as $existingMode) {
				if (strtolower($existingMode['name']) == __('off', __FILE__)) {
					throw new Exception(__("Vous ne pouvez faire un mode s'appelant Off car une commande Off existe déjà", __FILE__));
				}
				if (strtolower($existingMode['name']) == __('status', __FILE__)) {
					throw new Exception(__("Vous ne pouvez faire un mode s'appelant Status car une commande Status existe déjà", __FILE__));
				}
				if (strtolower($existingMode['name']) == __('thermostat', __FILE__)) {
					throw new Exception(__("Vous ne pouvez faire un mode s'appelant Thermostat car une commande Thermostat existe déjà", __FILE__));
				}
			}
		}
		foreach (array('presence_absenceTime', 'presence_presenceTime') as $key) {
			$delay = $this->getConfiguration($key, '');
			if ($delay !== '' && (!is_numeric($delay) || $delay < 0)) {
				throw new Exception(__("Les délais de présence et d'absence doivent être un nombre de minutes positif", __FILE__));
			}
		}
		$this->setCategory('heating', 1);
	}

	public function postInsert() {
		// Duplication : la copie repart avec les compteurs d'apprentissage d'un thermostat neuf (mêmes valeurs que preSave), les coefficients sont conservés
		$this->setConfiguration('coeff_indoor_cool_autolearn', 1);
		$this->setConfiguration('coeff_indoor_heat_autolearn', 1);
		$this->setConfiguration('coeff_outdoor_heat_autolearn', 0);
		$this->setConfiguration('coeff_outdoor_cool_autolearn', 0);
		$this->save(true);
	}

	public function postSave() {
		$lastReschedule = $this->getCmd(null, 'lastReschedule');
   		if (!is_object($lastReschedule)) {
        		$lastReschedule = new thermostatCmd();
        		$lastReschedule->setName(__('Dernier Reschedule', __FILE__));
        		$lastReschedule->setIsVisible(1);
        		$lastReschedule->setIsHistorized(1);
    		}
    		$lastReschedule->setEqLogic_id($this->getId());
    		$lastReschedule->setType('info');
    		$lastReschedule->setSubType('string');
    		$lastReschedule->setLogicalId('lastReschedule');
    		$lastReschedule->save();
		
		$order = $this->getCmd(null, 'order');
		if (!is_object($order)) {
			$order = new thermostatCmd();
			$order->setIsVisible(0);
			$order->setUnite('°C');
			$order->setName(__('Consigne', __FILE__));
			$order->setConfiguration('historizeMode', 'none');
			$order->setIsHistorized(1);
		}
		$order->setGeneric_type('THERMOSTAT_SETPOINT');
		$order->setEqLogic_id($this->getId());
		$order->setType('info');
		$order->setSubType('numeric');
		$order->setLogicalId('order');
		$order->setConfiguration('maxValue', $this->getConfiguration('order_max'));
		$order->setConfiguration('minValue', $this->getConfiguration('order_min'));
		$order->save();

		$thermostat = $this->getCmd(null, 'thermostat');
		if (!is_object($thermostat)) {
			$thermostat = new thermostatCmd();
			$thermostat->setUnite('°C');
			$thermostat->setName(__('Thermostat', __FILE__));
			$thermostat->setIsVisible(1);
			$thermostat->setTemplate('dashboard', 'button');
			$thermostat->setTemplate('mobile', 'button');
		}
		$thermostat->setGeneric_type('THERMOSTAT_SET_SETPOINT');
		$thermostat->setEqLogic_id($this->getId());
		$thermostat->setConfiguration('maxValue', $this->getConfiguration('order_max'));
		$thermostat->setConfiguration('minValue', $this->getConfiguration('order_min'));
		$thermostat->setType('action');
		$thermostat->setSubType('slider');
		$thermostat->setLogicalId('thermostat');
		$thermostat->setValue($order->getId());
		$thermostat->save();

		$status = $this->getCmd(null, 'status');
		if (!is_object($status)) {
			$status = new thermostatCmd();
			$status->setIsVisible(1);
			$status->setName(__('Statut', __FILE__));
		}
		$status->setGeneric_type('THERMOSTAT_STATE_NAME');
		$status->setEqLogic_id($this->getId());
		$status->setType('info');
		$status->setSubType('string');
		$status->setLogicalId('status');
		$status->save();

		$actif = $this->getCmd(null, 'actif');
		if (!is_object($actif)) {
			$actif = new thermostatCmd();
			$actif->setName(__('Actif', __FILE__));
			$actif->setIsVisible(0);
			$actif->setIsHistorized(1);
		}
		$actif->setGeneric_type('THERMOSTAT_STATE');
		$actif->setEqLogic_id($this->getId());
		$actif->setType('info');
		$actif->setSubType('binary');
		$actif->setLogicalId('actif');
		$actif->save();

		$lockState = $this->getCmd(null, 'lock_state');
		if (!is_object($lockState)) {
			$lockState = new thermostatCmd();
			$lockState->setTemplate('dashboard', 'lock');
			$lockState->setTemplate('mobile', 'lock');
			$lockState->setName(__('Verrouillage', __FILE__));
			$lockState->setIsVisible(0);
		}
		$lockState->setGeneric_type('THERMOSTAT_LOCK');
		$lockState->setEqLogic_id($this->getId());
		$lockState->setType('info');
		$lockState->setSubType('binary');
		$lockState->setLogicalId('lock_state');
		$lockState->save();

		$lock = $this->getCmd(null, 'lock');
		if (!is_object($lock)) {
			$lock = new thermostatCmd();
			$lock->setTemplate('dashboard', 'lock');
			$lock->setTemplate('mobile', 'lock');
			$lock->setName('lock');
			$lock->setOrder(1);
		}
		$lock->setGeneric_type('THERMOSTAT_SET_LOCK');
		$lock->setEqLogic_id($this->getId());
		$lock->setType('action');
		$lock->setSubType('other');
		$lock->setLogicalId('lock');
		if ($this->getConfiguration('hideLockCmd') == 1) {
			$lock->setIsVisible(0);
		} else {
			$lock->setIsVisible(1);
		}
		$lock->setValue($lockState->getId());
		$lock->save();

		$unlock = $this->getCmd(null, 'unlock');
		if (!is_object($unlock)) {
			$unlock = new thermostatCmd();
			$unlock->setTemplate('dashboard', 'lock');
			$unlock->setTemplate('mobile', 'lock');
			$unlock->setName('unlock');
			$unlock->setOrder(1);
		}
		$unlock->setGeneric_type('THERMOSTAT_SET_UNLOCK');
		$unlock->setEqLogic_id($this->getId());
		$unlock->setType('action');
		$unlock->setSubType('other');
		$unlock->setLogicalId('unlock');
		if ($this->getConfiguration('hideLockCmd') == 1) {
			$unlock->setIsVisible(0);
		} else {
			$unlock->setIsVisible(1);
		}
		$unlock->setValue($lockState->getId());
		$unlock->save();

		$temperature = $this->getCmd(null, 'temperature');
		if (!is_object($temperature)) {
			$temperature = new thermostatCmd();
			$temperature->setTemplate('dashboard', 'line');
			$temperature->setTemplate('mobile', 'line');
			$temperature->setName(__('Température', __FILE__));
			$temperature->setIsVisible(1);
			$temperature->setIsHistorized(1);
		}
		$temperature->setEqLogic_id($this->getId());
		$temperature->setType('info');
		$temperature->setSubType('numeric');
		$temperature->setLogicalId('temperature');
		$temperature->setUnite('°C');
		$value = '';
		preg_match_all("/#([0-9]*)#/", $this->getConfiguration('temperature_indoor'), $matches);
		foreach ($matches[1] as $cmd_id) {
			if (is_numeric($cmd_id)) {
				$cmd = cmd::byId($cmd_id);
				if (is_object($cmd) && $cmd->getType() == 'info') {
					$value .= '#' . $cmd_id . '#';
					break;
				}
			}
		}
		$temperature->setValue($value);
		$temperature->setGeneric_type('THERMOSTAT_TEMPERATURE');
		$temperature->save();
		if (!is_numeric($temperature->execCmd()) || $temperature->execCmd() == '') {
			$temperature->event($temperature->execute());
		}

		$temperature_outdoor = $this->getCmd(null, 'temperature_outdoor');
		if (!is_object($temperature_outdoor)) {
			$temperature_outdoor = new thermostatCmd();
			$temperature_outdoor->setTemplate('dashboard', 'line');
			$temperature_outdoor->setTemplate('mobile', 'line');
			$temperature_outdoor->setIsVisible(1);
			$temperature_outdoor->setIsHistorized(1);
			$temperature_outdoor->setName(__('Température extérieure', __FILE__));
		}
		$temperature_outdoor->setEqLogic_id($this->getId());
		$temperature_outdoor->setType('info');
		$temperature_outdoor->setSubType('numeric');
		$temperature_outdoor->setLogicalId('temperature_outdoor');
		$temperature_outdoor->setUnite('°C');

		$value = '';
		preg_match_all("/#([0-9]*)#/", $this->getConfiguration('temperature_outdoor'), $matches);
		foreach ($matches[1] as $cmd_id) {
			if (is_numeric($cmd_id)) {
				$cmd = cmd::byId($cmd_id);
				if (is_object($cmd) && $cmd->getType() == 'info') {
					$value .= '#' . $cmd_id . '#';
					break;
				}
			}
		}
		$temperature_outdoor->setValue($value);
		$temperature_outdoor->setGeneric_type('THERMOSTAT_TEMPERATURE_OUTDOOR');
		$temperature_outdoor->save();
		if (!is_numeric($temperature_outdoor->execCmd()) || $temperature_outdoor->execCmd() == '') {
			$temperature_outdoor->event($temperature_outdoor->execute());
		}

		$offsetheat = $this->getCmd(null, 'offset_heat');
		if (!is_object($offsetheat)) {
			$offsetheat = new thermostatCmd();
			$offsetheat->setName(__('Offset chauffage', __FILE__));
			$offsetheat->setIsVisible(0);
		}
		$offsetheat->setEqLogic_id($this->getId());
		$offsetheat->setType('action');
		$offsetheat->setSubType('slider');
		$offsetheat->setLogicalId('offset_heat');
		$offsetheat->setConfiguration('minValue', -100);
		$offsetheat->save();

		$offsetcool = $this->getCmd(null, 'offset_cool');
		if (!is_object($offsetcool)) {
			$offsetcool = new thermostatCmd();
			$offsetcool->setName(__('Offset froid', __FILE__));
			$offsetcool->setIsVisible(0);
		}
		$offsetcool->setEqLogic_id($this->getId());
		$offsetcool->setType('action');
		$offsetcool->setSubType('slider');
		$offsetcool->setLogicalId('offset_cool');
		$offsetcool->setConfiguration('minValue', -100);
		$offsetcool->save();

		$heatOnly = $this->getCmd(null, 'heat_only');
		if (!is_object($heatOnly)) {
			$heatOnly = new thermostatCmd();
			$heatOnly->setName(__('Chauffage seulement', __FILE__));
			$heatOnly->setIsVisible(0);
		}
		$heatOnly->setEqLogic_id($this->getId());
		$heatOnly->setType('action');
		$heatOnly->setSubType('other');
		$heatOnly->setLogicalId('heat_only');
		$heatOnly->save();

		$coolOnly = $this->getCmd(null, 'cool_only');
		if (!is_object($coolOnly)) {
			$coolOnly = new thermostatCmd();
			$coolOnly->setIsVisible(0);
			$coolOnly->setName(__('Climatisation seulement', __FILE__));
		}
		$coolOnly->setEqLogic_id($this->getId());
		$coolOnly->setType('action');
		$coolOnly->setSubType('other');
		$coolOnly->setLogicalId('cool_only');
		$coolOnly->save();

		$allAllow = $this->getCmd(null, 'all_allow');
		if (!is_object($allAllow)) {
			$allAllow = new thermostatCmd();
		}
		$allAllow->setEqLogic_id($this->getId());
		$allAllow->setName(__('Tout autorisé', __FILE__));
		$allAllow->setType('action');
		$allAllow->setSubType('other');
		$allAllow->setLogicalId('all_allow');
		$allAllow->setIsVisible(0);
		$allAllow->save();

		$mode = $this->getCmd(null, 'mode');
		if (!is_object($mode)) {
			$mode = new thermostatCmd();
			$mode->setName(__('Mode', __FILE__));
			$mode->setIsVisible(1);
		}
		$mode->setGeneric_type('THERMOSTAT_MODE');
		$mode->setEqLogic_id($this->getId());
		$mode->setType('info');
		$mode->setSubType('string');
		$mode->setLogicalId('mode');
		$mode->save();

		$off = $this->getCmd(null, 'off');
		if (!is_object($off)) {
			$off = new thermostatCmd();
			$off->setIsVisible(1);
			$off->setName(__('Off', __FILE__));
		}
		$off->setGeneric_type('THERMOSTAT_SET_MODE');
		$off->setEqLogic_id($this->getId());
		$off->setType('action');
		$off->setSubType('other');
		$off->setLogicalId('off');
		$off->setValue($mode->getId());
		$off->save();

		if ($this->getConfiguration('engine', 'temporal') == 'temporal') {
			$deltaOrder = $this->getCmd(null, 'deltaOrder');
			if (!is_object($deltaOrder)) {
				$deltaOrder = new thermostatCmd();
				$deltaOrder->setUnite('°C');
				$deltaOrder->setName(__('Delta consigne', __FILE__));
				$deltaOrder->setIsVisible(0);
			}
			$deltaOrder->setEqLogic_id($this->getId());
			$deltaOrder->setConfiguration('maxValue', 5);
			$deltaOrder->setConfiguration('minValue', 0);
			$deltaOrder->setType('action');
			$deltaOrder->setSubType('slider');
			$deltaOrder->setLogicalId('deltaOrder');
			$deltaOrder->save();

			$cmd = $this->getCmd(null, 'coeff_indoor_heat');
			if (!is_object($cmd)) {
				$cmd = new thermostatCmd();
				$cmd->setName(__('Coefficient chaud', __FILE__));
				$cmd->setIsVisible(0);
				$cmd->setIsHistorized(1);
			}
			$cmd->setEqLogic_id($this->getId());
			$cmd->setType('info');
			$cmd->setSubType('numeric');
			$cmd->setLogicalId('coeff_indoor_heat');
			$cmd->save();

			$cmd = $this->getCmd(null, 'coeff_outdoor_heat');
			if (!is_object($cmd)) {
				$cmd = new thermostatCmd();
				$cmd->setName(__('Isolation chaud', __FILE__));
				$cmd->setIsVisible(0);
				$cmd->setIsHistorized(1);
			}
			$cmd->setEqLogic_id($this->getId());
			$cmd->setType('info');
			$cmd->setSubType('numeric');
			$cmd->setLogicalId('coeff_outdoor_heat');
			$cmd->save();

			$cmd = $this->getCmd(null, 'coeff_indoor_cool');
			if (!is_object($cmd)) {
				$cmd = new thermostatCmd();
				$cmd->setName(__('Coefficient froid', __FILE__));
				$cmd->setIsVisible(0);
				$cmd->setIsHistorized(1);
			}
			$cmd->setEqLogic_id($this->getId());
			$cmd->setType('info');
			$cmd->setSubType('numeric');
			$cmd->setLogicalId('coeff_indoor_cool');
			$cmd->save();

			$cmd = $this->getCmd(null, 'coeff_outdoor_cool');
			if (!is_object($cmd)) {
				$cmd = new thermostatCmd();
				$cmd->setName(__('Isolation froid', __FILE__));
				$cmd->setIsVisible(0);
				$cmd->setIsHistorized(1);
			}
			$cmd->setEqLogic_id($this->getId());
			$cmd->setType('info');
			$cmd->setSubType('numeric');
			$cmd->setLogicalId('coeff_outdoor_cool');
			$cmd->save();
		} else {
			$cmd = $this->getCmd(null, 'deltaOrder');
			if (is_object($cmd)) {
				$cmd->remove();
			}
			$cmd = $this->getCmd(null, 'coeff_indoor_heat');
			if (is_object($cmd)) {
				$cmd->remove();
			}
			$cmd = $this->getCmd(null, 'coeff_outdoor_heat');
			if (is_object($cmd)) {
				$cmd->remove();
			}
			$cmd = $this->getCmd(null, 'coeff_indoor_cool');
			if (is_object($cmd)) {
				$cmd->remove();
			}
			$cmd = $this->getCmd(null, 'coeff_outdoor_cool');
			if (is_object($cmd)) {
				$cmd->remove();
			}
		}

		if ($this->getConfiguration('consumption') != '') {
			$performance = $this->getCmd(null, 'performance');
			if (!is_object($performance)) {
				$performance = new thermostatCmd();
				$performance->setIsVisible(0);
				$performance->setName(__('Performance', __FILE__));
			}
			$performance->setEqLogic_id($this->getId());
			$performance->setType('info');
			$performance->setSubType('numeric');
			$performance->setLogicalId('performance');
			$performance->setIsHistorized(1);
			$performance->setDisplay('groupingType', 'high::day');
			$performance->setConfiguration('historizeMode', 'max');
			$performance->setUnite('kWh/DJU');
			$performance->save();
			$listener = listener::byClassAndFunction(__CLASS__, 'updatePerformance', array('thermostat_id' => intval($this->getId())));
			if (!is_object($listener)) {
				$listener = new listener();
			}
			$listener->setClass('thermostat');
			$listener->setFunction('updatePerformance');
			$listener->setOption(array('thermostat_id' => intval($this->getId())));
			$listener->emptyEvent();
			preg_match_all("/#([0-9]*)#/", $this->getConfiguration('consumption'), $matches);
			foreach ($matches[1] as $cmd_id) {
				$listener->addEvent($cmd_id);
			}
			$listener->addEvent($this->getCmd(null, 'temperature_outdoor')->getId());
			$listener->save();
		}

		if ($this->getConfiguration('customCmd', '') != '') {
			$customCmd = $this->getCmd(null, 'customCmd');
			if (!is_object($customCmd)) {
				$customCmd = new thermostatCmd();
				$customCmd->setTemplate('dashboard', 'line');
				$customCmd->setTemplate('mobile', 'line');
				$customCmd->setIsVisible(1);
			}
			$customCmd->setEqLogic_id($this->getId());
			$customCmd->setLogicalId('customCmd');
			$customCmd->setType('info');
			$value = '';
			preg_match_all("/#([0-9]*)#/", $this->getConfiguration('customCmd'), $matches);
			foreach ($matches[1] as $cmd_id) {
				if (is_numeric($cmd_id)) {
					$cmd = cmd::byId($cmd_id);
					if (is_object($cmd) && $cmd->getType() == 'info') {
						$customCmdName = $cmd->getName();
						$customCmdSubType = $cmd->getSubType();
						$customCmdUnite = $cmd->getUnite();
						$customCmdGeneric = $cmd->getGeneric_type();
						$value .= '#' . $cmd_id . '#';
						$customCmd->setValue($value);
						$customCmd->setSubType($customCmdSubType);
						$customCmd->setName($customCmdName);
						$customCmd->setUnite($customCmdUnite);
						$customCmd->setGeneric_type($customCmdGeneric);
						$customCmd->save();
						break;
					}
				}
			}
			if ($customCmd->execCmd() == '') {
				$customCmd->event($customCmd->execute());
			}
		} else if (is_object($customCmd = $this->getCmd(null, 'customCmd'))) {
			$customCmd->remove();
		}

		$knowModes = array();
		if (is_array($this->getConfiguration('existingMode'))) {
			foreach ($this->getConfiguration('existingMode') as $existingMode) {
				$knowModes[$existingMode['name']] = $existingMode;
			}
		}
		foreach ($this->getCmd() as $cmd) {
			if ($cmd->getLogicalId() == 'modeAction') {
				if (isset($knowModes[$cmd->getName()])) {
					$cmd->setGeneric_type('THERMOSTAT_SET_MODE');
					if (isset($knowModes[$cmd->getName()]['isVisible'])) {
						$cmd->setIsVisible($knowModes[$cmd->getName()]['isVisible']);
					}
					$cmd->setValue($mode->getId());
					$cmd->save();
					unset($knowModes[$cmd->getName()]);
				} else {
					$cmd->remove();
				}
			}
		}
		foreach ($knowModes as $knowMode) {
			$modeAction = new thermostatCmd();
			$modeAction->setEqLogic_id($this->getId());
			$modeAction->setName($knowMode['name']);
			$modeAction->setType('action');
			$modeAction->setSubType('other');
			$modeAction->setLogicalId('modeAction');
			if (isset($knowMode['isVisible'])) {
				$modeAction->setIsVisible($knowMode['isVisible']);
			}
			$modeAction->setGeneric_type('THERMOSTAT_SET_MODE');
			$modeAction->setValue($mode->getId());
			$modeAction->save();
		}

		if ($this->getIsEnable() == 1) {
			$windows = $this->getConfiguration('window');
			if (is_array($windows) && count($windows) > 0) {
				$listener = listener::byClassAndFunction(__CLASS__, 'window', array('thermostat_id' => intval($this->getId())));
				if (!is_object($listener)) {
					$listener = new listener();
				}
				$listener->setClass('thermostat');
				$listener->setFunction('window');
				$listener->setOption(array('thermostat_id' => intval($this->getId())));
				$listener->emptyEvent();
				foreach ($windows as $window) {
					$listener->addEvent($window['cmd']);
				}
				$listener->save();
			} else {
				$listener = listener::byClassAndFunction(__CLASS__, 'window', array('thermostat_id' => intval($this->getId())));
				if (is_object($listener)) {
					$listener->remove();
				}
			}

			$presenceCmds = array();
			if ($this->getConfiguration('presence_absentMode', '') !== '' && is_array($this->getConfiguration('presence'))) {
				foreach ($this->getConfiguration('presence') as $presence) {
					if (isset($presence['cmd']) && trim($presence['cmd']) != '') {
						$presenceCmds[] = $presence['cmd'];
					}
				}
			}
			if (count($presenceCmds) > 0) {
				$listener = listener::byClassAndFunction(__CLASS__, 'presence', array('thermostat_id' => intval($this->getId())));
				if (!is_object($listener)) {
					$listener = new listener();
				}
				$listener->setClass('thermostat');
				$listener->setFunction('presence');
				$listener->setOption(array('thermostat_id' => intval($this->getId())));
				$listener->emptyEvent();
				foreach ($presenceCmds as $presenceCmd) {
					$listener->addEvent($presenceCmd);
				}
				$listener->save();
			} else {
				$listener = listener::byClassAndFunction(__CLASS__, 'presence', array('thermostat_id' => intval($this->getId())));
				if (is_object($listener)) {
					$listener->remove();
				}
				$this->setCache('presence::state', '');
				$this->setCache('presence::applied', '');
			}

			if ($this->getConfiguration('engine', 'temporal') == 'hysteresis') {
				$listener = listener::byClassAndFunction(__CLASS__, 'hysteresis', array('thermostat_id' => intval($this->getId())));
				if (!is_object($listener)) {
					$listener = new listener();
				}
				$listener->setClass('thermostat');
				$listener->setFunction('hysteresis');
				$listener->setOption(array('thermostat_id' => intval($this->getId())));
				$listener->emptyEvent();
				preg_match_all("/#([0-9]*)#/", $this->getConfiguration('temperature_indoor'), $matches);
				foreach ($matches[1] as $cmd_id) {
					$listener->addEvent($cmd_id);
				}
				$listener->save();
				$power = $this->getCmd(null, 'power');
				if (is_object($power)) {
					$power->remove();
				}
			} else {
				$listener = listener::byClassAndFunction(__CLASS__, 'hysteresis', array('thermostat_id' => intval($this->getId())));
				if (is_object($listener)) {
					$listener->remove();
				}
				$power = $this->getCmd(null, 'power');
				if (!is_object($power)) {
					$power = new thermostatCmd();
					$power->setTemplate('dashboard', 'line');
					$power->setTemplate('mobile', 'line');
					$power->setName(__('Puissance', __FILE__));
					$power->setIsVisible(1);
					$power->setIsHistorized(1);
					$power->setConfiguration('historizeMode', 'none');
				}
				$power->setEqLogic_id($this->getId());
				$power->setType('info');
				$power->setSubType('numeric');
				$power->setLogicalId('power');
				$power->setUnite('%');
				$power->save();
			}
			if ($this->getConfiguration('engine', 'temporal') != 'temporal' || $this->getIsEnable() != 1) {
				$cron = cron::byClassAndFunction(__CLASS__, 'pull', array('thermostat_id' => intval($this->getId())));
				if (is_object($cron)) {
					$this->stopThermostat();
					$cron->remove();
				}
			}
		} else {
			$cron = cron::byClassAndFunction(__CLASS__, 'pull', array('thermostat_id' => intval($this->getId())));
			if (is_object($cron)) {
				$cron->remove();
			}
			$cron = cron::byClassAndFunction(__CLASS__, 'pull', array('thermostat_id' => intval($this->getId()), 'stop' => intval(1)));
			if (is_object($cron)) {
				$cron->remove();
			}
			$listener = listener::byClassAndFunction(__CLASS__, 'window', array('thermostat_id' => intval($this->getId())));
			if (is_object($listener)) {
				$listener->remove();
			}
			$listener = listener::byClassAndFunction(__CLASS__, 'presence', array('thermostat_id' => intval($this->getId())));
			if (is_object($listener)) {
				$listener->remove();
			}
			$listener = listener::byClassAndFunction(__CLASS__, 'hysteresis', array('thermostat_id' => intval($this->getId())));
			if (is_object($listener)) {
				$listener->remove();
			}
			$listener = listener::byClassAndFunction(__CLASS__, 'updatePerformance', array('thermostat_id' => intval($this->getId())));
			if (is_object($listener)) {
				$listener->remove();
			}
		}
	}

	public function heat($_repeat = false) {
		$this->getCmd(null, 'status')->event(__('Chauffage', __FILE__));
		if (!$_repeat) {
			if ($this->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__) || $this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
				return false;
			}
			if ($this->getConfiguration('allow_mode', 'all') != 'all' && $this->getConfiguration('allow_mode', 'all') != 'heat') {
				$this->stopThermostat();
				return false;
			}
			if (count($this->getConfiguration('heating')) == 0) {
				$this->stopThermostat();
				return false;
			}
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Action chauffage', __FILE__));
		$consigne = $this->getCmd(null, 'order')->execCmd();
		foreach ($this->getConfiguration('heating') as $action) {
			try {
				$cmd = cmd::byId(str_replace('#', '', $action['cmd']));
				if (is_object($cmd) && $this->getId() == $cmd->getEqLogic_id()) {
					continue;
				}
				$options = array();
				if (isset($action['options'])) {
					$options = $action['options'];
					foreach ($options as $key => $value) {
						$options[$key] = str_replace('#slider#', $consigne, $value);
					}
				}
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
			} catch (Exception $e) {
				log::add(__CLASS__, 'error', $this->getHumanName() . ' ' . __("Erreur lors de l'exécution de", __FILE__) . ' ' . $action['cmd'] . '. ' . __('Détails', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		if (!$_repeat) {
			$this->refresh();
			$this->setCache('lastState', 'heat');
			$this->getCmd(null, 'actif')->event(1);
		}
		return true;
	}

	public function cool($_repeat = false) {
		$this->getCmd(null, 'status')->event(__('Climatisation', __FILE__));
		if (!$_repeat) {
			if ($this->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__) || $this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
				return false;
			}
			if ($this->getConfiguration('allow_mode', 'all') != 'all' && $this->getConfiguration('allow_mode', 'all') != 'cool') {
				$this->stopThermostat();
				return false;
			}
			if (count($this->getConfiguration('cooling')) == 0) {
				$this->stopThermostat();
				return false;
			}
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Action froid', __FILE__));
		$consigne = $this->getCmd(null, 'order')->execCmd();
		foreach ($this->getConfiguration('cooling') as $action) {
			try {
				$cmd = cmd::byId(str_replace('#', '', $action['cmd']));
				if (is_object($cmd) && $this->getId() == $cmd->getEqLogic_id()) {
					continue;
				}
				$options = array();
				if (isset($action['options'])) {
					$options = $action['options'];
					foreach ($options as $key => $value) {
						$options[$key] = str_replace('#slider#', $consigne, $value);
					}
				}
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
			} catch (Exception $e) {
				log::add(__CLASS__, 'error', $this->getHumanName() . ' ' . __("Erreur lors de l'exécution de", __FILE__) . ' ' . $action['cmd'] . '. ' . __('Détails', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		if (!$_repeat) {
			$this->refresh();
			$this->setCache('lastState', 'cool');
			$this->getCmd(null, 'actif')->event(1);
		}
		return true;
	}

	public function stopThermostat($_repeat = false, $_suspend = false) {
		if (!$_repeat && $this->getCmd(null, 'status')->execCmd() == __('Arrêté', __FILE__)) {
			$power = $this->getCmd(null, 'power');
			if (is_object($power) && $power->execCmd() > 0) {
				$_repeat = true;
			}else{
			   return;
			}
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Action stop', __FILE__));
		$consigne = $this->getCmd(null, 'order')->execCmd();
		foreach ($this->getConfiguration('stoping') as $action) {
			try {
				$cmd = cmd::byId(str_replace('#', '', $action['cmd']));
				if (is_object($cmd) && $this->getId() == $cmd->getEqLogic_id()) {
					continue;
				}
				$options = array();
				if (isset($action['options'])) {
					$options = $action['options'];
					foreach ($options as $key => $value) {
						$options[$key] = str_replace('#slider#', $consigne, $value);
					}
				}
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
			} catch (Exception $e) {
				log::add(__CLASS__, 'error', $this->getHumanName() . ' ' . __("Erreur lors de l'exécution de", __FILE__) . ' ' . $action['cmd'] . '. ' . __('Détails', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		$power = $this->getCmd(null, 'power');
		if (is_object($power)) {
			$power->event(0);
		}
		$this->getCmd(null, 'actif')->event(0);

		if (!$_suspend) {
			$this->getCmd(null, 'status')->event(__('Arrêté', __FILE__));
		}
		if ($_repeat) {
			return;
		}
		$this->save();
	}

	public function orderChange() {
		if ($this->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__) || $this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
			return;
		}
		if (!is_array($this->getConfiguration('orderChange')) || count($this->getConfiguration('orderChange')) == 0) {
			return;
		}
		$consigne = $this->getCmd(null, 'order')->execCmd();
		foreach ($this->getConfiguration('orderChange') as $action) {
			try {
				$cmd = cmd::byId(str_replace('#', '', $action['cmd']));
				if (is_object($cmd) && $this->getId() == $cmd->getEqLogic_id()) {
					continue;
				}
				$options = array();
				if (isset($action['options'])) {
					$options = $action['options'];
					foreach ($options as $key => $value) {
						$options[$key] = str_replace('#slider#', $consigne, $value);
					}
				}
				$options['modeChange'] = true;
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
			} catch (Exception $e) {
				log::add(__CLASS__, 'error', $this->getHumanName() . ' ' . __("Erreur lors de l'exécution de", __FILE__) . ' ' . $action['cmd'] . '. ' . __('Détails', __FILE__) . ' : ' . $e->getMessage());
			}
		}
	}

	/**
	 * Report each new sensor fault once, independently of the regulation engine.
	 * Engines report timeouts/invalid values immediately; cron still reports thresholds.
	 */
	public function checkSensorFailure($_temperature, $_temp_in, $_notifyThresholds = true) {
		if ($this->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__) || $this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
			return array();
		}
		$failures = array();
		$collectDate = $_temperature->getCollectDate();
		$collectTime = ($collectDate != '') ? strtotime($collectDate) : false;
		$maxTime = $this->getConfiguration('maxTimeUpdateTemp');
		if (is_numeric($maxTime) && $maxTime > 0 && $collectTime !== false && $collectTime < (time() - $maxTime * 60)) {
			$failures['timeout'] = sprintf(__('Aucune mise à jour de la température depuis %s minutes (délai maximal : %s minutes, dernière réception : %s)', __FILE__), round((time() - $collectTime) / 60, 1), $maxTime, $collectDate);
		}
		if (!is_numeric($_temp_in)) {
			$failures['invalid_temperature'] = __('Température intérieure invalide', __FILE__) . ' : ' . json_encode($_temp_in);
		} else {
			$min = $this->getConfiguration('temperature_indoor_min');
			$max = $this->getConfiguration('temperature_indoor_max');
			if (is_numeric($min) && $_temp_in < $min) {
				$failures['temperature_low'] = sprintf(__('Température intérieure %s °C inférieure au minimum autorisé %s °C', __FILE__), $_temp_in, $min);
			}
			if (is_numeric($max) && $_temp_in > $max) {
				$failures['temperature_high'] = sprintf(__('Température intérieure %s °C supérieure au maximum autorisé %s °C', __FILE__), $_temp_in, $max);
			}
		}
		$reasons = array_keys($failures);
		$message = (count($failures) > 0) ? $this->getHumanName() . ' : ' . implode(' ; ', $failures) : '';
		$reported = $this->getCache('sensor_failure_causes', array());
		$reported = is_array($reported) ? array_values(array_intersect($reported, $reasons)) : array();
		$newReasons = array_diff($reasons, $reported);
		if (!$_notifyThresholds) {
			$newReasons = array_intersect($newReasons, array('timeout', 'invalid_temperature'));
		}
		// Events and actions may trigger another calculation: mark causes first.
		$this->setCache('sensor_failure_causes', count($newReasons) > 0 ? $reasons : $reported);
		if (count($newReasons) > 0) {
			log::add(__CLASS__, 'error', $message);
			$this->failure(999, array(
				'#failure_reason#' => implode(',', $reasons),
				'#failure_message#' => $message,
				'#temperature#' => is_scalar($_temp_in) ? (string) $_temp_in : json_encode($_temp_in),
				'#last_collect#' => $collectDate,
			));
		} else if (isset($failures['timeout']) || isset($failures['invalid_temperature'])) {
			$this->checkAndUpdateCmd('status', __('Défaillance sonde', __FILE__));
		}
		return $failures;
	}

	/**
	 * Sonde de nouveau valide alors que le statut est resté « Défaillance sonde » : les moteurs ne régulent pas
	 * pendant la défaillance et le temporel ne repasse qu'au cycle suivant. Appelée par le cron (jamais depuis un
	 * moteur, pour éviter la récursion) : relance le moteur, qui décide lui-même avec la nouvelle température.
	 */
	public function sensorRecovered() {
		log::add(__CLASS__, 'info', $this->getHumanName() . ' ' . __('Sonde de nouveau opérationnelle, relance du calcul', __FILE__));
		if ($this->getConfiguration('engine', 'temporal') == 'temporal') {
			thermostat::temporal(array('thermostat_id' => $this->getId()));
		} else if ($this->getConfiguration('engine', 'temporal') == 'hysteresis') {
			thermostat::hysteresis(array('thermostat_id' => $this->getId()));
		}
		// Le moteur n'a rien décidé (hystérésis dans la plage, cycle trop court) : arrêt, pour ne pas relancer le calcul chaque minute
		if ($this->getCmd(null, 'status')->execCmd() == __('Défaillance sonde', __FILE__)) {
			$this->stopThermostat();
		}
	}

	public function failure($_failureRepeat = 999, $_context = array()) {
		if ($this->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__) || $this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
			return;
		}
		$this->getCmd(null, 'status')->event(__('Défaillance sonde', __FILE__));
		if (!is_array($this->getConfiguration('failure')) || count($this->getConfiguration('failure')) == 0) {
			return;
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Action défaillance sonde', __FILE__));
		$consigne = $this->getCmd(null, 'order')->execCmd();
		$replacements = array_merge(array('#failure_reason#' => '', '#failure_message#' => __('Défaillance sonde', __FILE__), '#temperature#' => '', '#last_collect#' => ''), $_context);
		$replacements['#slider#'] = (string) $consigne;
		foreach ($this->getConfiguration('failure') as $action) {
			try {
				$options = array();
				if (isset($action['options'])) {
					$options = $action['options'];
					array_walk_recursive($options, function (&$value) use ($replacements) {
						if (is_string($value)) {
							$value = strtr($value, $replacements);
						}
					});
				}
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
			} catch (Exception $e) {
				log::add(__CLASS__, 'error', $this->getHumanName() . ' ' . __("Erreur lors de l'exécution de", __FILE__) . ' ' . $action['cmd'] . '. ' . __('Détails', __FILE__) . ' : ' . $e->getMessage());
			}
		}
	}

	public function failureActuator() {
		if ($this->getCmd(null, 'mode')->execCmd() == __('Off', __FILE__) || $this->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
			return;
		}
		if (!is_array($this->getConfiguration('failureActuator')) || count($this->getConfiguration('failureActuator')) == 0) {
			return;
		}
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' ' . __('Action défaillance chauffage', __FILE__));
		$consigne = $this->getCmd(null, 'order')->execCmd();
		foreach ($this->getConfiguration('failureActuator') as $action) {
			try {
				$options = array();
				if (isset($action['options'])) {
					$options = $action['options'];
					foreach ($options as $key => $value) {
						$options[$key] = str_replace('#slider#', $consigne, $value);
					}
				}
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
			} catch (Exception $e) {
				log::add(__CLASS__, 'error', $this->getHumanName() . ' ' . __("Erreur lors de l'exécution de", __FILE__) . ' ' . $action['cmd'] . '. ' . __('Détails', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		$this->getCmd(null, 'status')->event(__('Défaillance chauffage', __FILE__));
	}

	public function executeMode($_name) {
		$thermostatCmd = false;
		$consigne = $this->getCmd(null, 'order')->execCmd();
		foreach ($this->getConfiguration('existingMode') as $existingMode) {
			if ($_name == $existingMode['name']) {
				foreach ($existingMode['actions'] as $action) {
					try {
						$options = array();
						if (isset($action['options'])) {
							$options = $action['options'];
							foreach ($options as $key => $value) {
								$options[$key] = str_replace('#slider#', $consigne, $value);
							}
						}
						$cmd = (is_numeric(str_replace('#', '', $action['cmd']))) ? cmd::byString($action['cmd']) : '';
						if (is_object($cmd) && $cmd->getEqLogic_id() == $this->getId() && $cmd->getLogicalId() == 'thermostat') {
							$thermostatCmd = true;
							$this->getCmd(null, 'order')->event(scenarioExpression::createAndExec('condition', $options['slider']));
						} else {
							scenarioExpression::createAndExec('action', $action['cmd'], $options);
						}
					} catch (Exception $e) {
						log::add(__CLASS__, 'error', $this->getHumanName() . ' ' . __("Erreur lors de l'exécution de", __FILE__) . ' ' . $action['cmd'] . '. ' . __('Détails', __FILE__) . ' : ' . $e->getMessage());
					}
				}
			}
		}
		$this->getCmd(null, 'mode')->event($_name);
		if ($thermostatCmd == true) {
			$this->orderChange();
		}
		if ($this->getConfiguration('engine', 'temporal') == 'temporal') {
			thermostat::temporal(array('thermostat_id' => $this->getId()));
		}
		if ($this->getConfiguration('engine', 'temporal') == 'hysteresis') {
			thermostat::hysteresis(array('thermostat_id' => $this->getId()));
		}
	}

	public function runtimeByDay($_startDate = null, $_endDate = null) {
		$actifCmd = $this->getCmd(null, 'actif');
		if (!is_object($actifCmd)) {
			return array();
		}
		$return = array();
		$prevValue = 0;
		$prevDatetime = 0;
		$day = null;
		$day = strtotime($_startDate . ' 00:00:00 UTC');
		$endDatetime = strtotime($_endDate . ' 00:00:00 UTC');
		while ($day <= $endDatetime) {
			$return[date('Y-m-d', $day)] = array($day * 1000, 0);
			$day = $day + 3600 * 24;
		}
		foreach ($actifCmd->getHistory($_startDate, $_endDate) as $history) {
			if (date('Y-m-d', strtotime($history->getDatetime())) != $day && $prevValue == 1 && $day != null) {
				if (strtotime($day . ' 23:59:59') > $prevDatetime) {
					$return[$day][1] += (strtotime($day . ' 23:59:59') - $prevDatetime) / 60;
				}
				$prevDatetime = strtotime(date('Y-m-d 00:00:00', strtotime($history->getDatetime())));
			}
			$day = date('Y-m-d', strtotime($history->getDatetime()));
			if (!isset($return[$day])) {
				$return[$day] = array(strtotime($day . ' 00:00:00 UTC') * 1000, 0);
			}
			if ($history->getValue() == 1 && $prevValue == 0) {
				$prevDatetime = strtotime($history->getDatetime());
				$prevValue = 1;
			}
			if ($history->getValue() == 0 && $prevValue == 1) {
				if ($prevDatetime > 0 && strtotime($history->getDatetime()) > $prevDatetime) {
					$return[$day][1] += (strtotime($history->getDatetime()) - $prevDatetime) / 60;
				}
				$prevValue = 0;
			}
		}
		return $return;
	}

	public function calculDju($_date = null) {
		if ($_date == null) {
			$_date = date('Y-m-d');
		}
		$cmd = $this->getCmd(null, 'temperature_outdoor');
		if (!is_object($cmd)) {
			return null;
		}
		$stats = $cmd->getStatistique($_date . ' 00:00:01', $_date . ' 23:59:59');
		if (!isset($stats['min']) || !isset($stats['max'])) {
			return null;
		}
		return 18 - (($stats['min'] + $stats['max']) / 2);
	}
}

class thermostatCmd extends cmd {

	public function dontRemoveCmd() {
		return true;
	}

	public function execute($_options = array()) {
		$eqLogic = $this->getEqLogic();
		$lockState = $eqLogic->getCmd(null, 'lock_state');

		if ($this->getLogicalId() == 'deltaOrder') {
			$eqLogic->setCache('deltaOrder', $_options['slider']);
			return;
		} else if ($this->getLogicalId() == 'lock') {
			$lockState->event(1);
		} else if ($this->getLogicalId() == 'unlock') {
			$lockState->event(0);
		} else if ($this->getLogicalId() == 'offset_heat' || $this->getLogicalId() == 'offset_cool') {
			if (is_numeric($_options['slider'])) {
				$eqLogic->setConfiguration($this->getLogicalId(), $_options['slider']);
				$eqLogic->save();
			}
		} else if ($this->getLogicalId() == 'temperature') {
			return round(jeedom::evaluateExpression($eqLogic->getConfiguration('temperature_indoor',0)), 1);
		} else if ($this->getLogicalId() == 'temperature_outdoor') {
			return round(jeedom::evaluateExpression($eqLogic->getConfiguration('temperature_outdoor',0)), 1);
		} else if ($this->getLogicalId() == 'customCmd') {
			return jeedom::evaluateExpression($eqLogic->getConfiguration('customCmd'));
		} else if ($this->getLogicalId() == 'cool_only') {
			$eqLogic->setConfiguration('allow_mode', 'cool');
			$eqLogic->save();
			if ($eqLogic->getConfiguration('engine', 'temporal') == 'temporal') {
				thermostat::temporal(array('thermostat_id' => $eqLogic->getId()));
			} else if ($eqLogic->getConfiguration('engine', 'temporal') == 'hysteresis') {
				thermostat::hysteresis(array('thermostat_id' => $eqLogic->getId()));
			}
		} else if ($this->getLogicalId() == 'heat_only') {
			$eqLogic->setConfiguration('allow_mode', 'heat');
			$eqLogic->save();
			if ($eqLogic->getConfiguration('engine', 'temporal') == 'temporal') {
				thermostat::temporal(array('thermostat_id' => $eqLogic->getId()));
			} else if ($eqLogic->getConfiguration('engine', 'temporal') == 'hysteresis') {
				thermostat::hysteresis(array('thermostat_id' => $eqLogic->getId()));
			}
		} else if ($this->getLogicalId() == 'all_allow') {
			$eqLogic->setConfiguration('allow_mode', 'all');
			$eqLogic->save();
			if ($eqLogic->getConfiguration('engine', 'temporal') == 'temporal') {
				thermostat::temporal(array('thermostat_id' => $eqLogic->getId()));
			} else if ($eqLogic->getConfiguration('engine', 'temporal') == 'hysteresis') {
				thermostat::hysteresis(array('thermostat_id' => $eqLogic->getId()));
			}
		}
		if (!is_object($lockState) || $lockState->execCmd() == 1) {
			$eqLogic->refreshWidget();
			return;
		}
		if ($this->getLogicalId() == 'modeAction') {
			$eqLogic->executeMode($this->getName());
		} else if ($this->getLogicalId() == 'off') {
			$eqLogic->stopThermostat(false);
			$eqLogic->getCmd(null, 'mode')->event(__('Off', __FILE__));
			$eqLogic->getCmd(null, 'status')->event(__('Arrêté', __FILE__));
		} else if ($this->getLogicalId() == 'thermostat') {
			if (!isset($_options['slider']) || $_options['slider'] === '' || !is_numeric($_options['slider'])) {
				return;
			}
			$changed = ($eqLogic->getCmd(null, 'order')->execCmd() != $_options['slider']);
			$eqLogic->getCmd(null, 'order')->event($_options['slider']);
			if (!isset($_options['modeChange'])) {
				$eqLogic->getCmd(null, 'mode')->event(__('Aucun', __FILE__));
			}
			if ($eqLogic->getCmd(null, 'status')->execCmd() == __('Suspendu', __FILE__)) {
				return;
			}
			$eqLogic->orderChange();
			if ($changed) {
				if ($eqLogic->getConfiguration('engine', 'temporal') == 'temporal') {
					thermostat::temporal(array('thermostat_id' => $eqLogic->getId()));
				} else if ($eqLogic->getConfiguration('engine', 'temporal') == 'hysteresis') {
					thermostat::hysteresis(array('thermostat_id' => $eqLogic->getId()));
				}
			}
		}
	}
}
