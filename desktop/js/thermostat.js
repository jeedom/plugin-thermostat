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

$("#div_heat").sortable({ axis: "y", cursor: "move", items: ".heat", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true })
$("#div_cool").sortable({ axis: "y", cursor: "move", items: ".cool", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true })
$("#div_stop").sortable({ axis: "y", cursor: "move", items: ".stop", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true })
$("#div_orderChange").sortable({ axis: "y", cursor: "move", items: ".orderChange", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true })
$("#div_failureActuator").sortable({ axis: "y", cursor: "move", items: ".failureActuator", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true })
$("#div_failure").sortable({ axis: "y", cursor: "move", items: ".failure", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true })

$("#eqlogictab").off('click', '.listCmdInfo').on('click', '.listCmdInfo', function() {
  var el = $(this).closest('.form-group').find('.eqLogicAttr')
  jeedom.cmd.getSelectModal({ cmd: { type: 'info' } }, function(result) {
    if (el.attr('data-concat') == 1) {
      el.atCaret('insert', result.human)
    } else {
      el.value(result.human)
    }
  })
})

$('body').off('click', '.rename').on('click', '.rename', function() {
  var el = $(this)
  bootbox.prompt("{{Nouveau nom du mode ?}}", function(result) {
    if (result !== null) {
      el.text(result)
      el.closest('.mode').find('.modeAttr[data-l1key=name]').value(result)
    }
  })
})

$("body").off('click', '.listCmdAction').on('click', '.listCmdAction', function() {
  var type = $(this).attr('data-type')
  var el = $(this).closest('.' + type).find('.expressionAttr[data-l1key=cmd]')
  jeedom.cmd.getSelectModal({ cmd: { type: 'action' } }, function(result) {
    el.value(result.human)
    jeedom.cmd.displayActionOption(el.value(), '', function(html) {
      el.closest('.' + type).find('.actionOptions').html(html)
    })

  })
})

$('#bt_cronGenerator').off('click').on('click', function() {
  jeedom.getCronSelectModal({}, function(result) {
    $('.eqLogicAttr[data-l1key=configuration][data-l2key=repeat_commande_cron]').value(result.value)
  })
})

$('#bt_razLearning').off('click').on('click', function() {
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_indoor_heat_autolearn]').value(1)
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_indoor_cool_autolearn]').value(1)
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_outdoor_heat_autolearn]').value(1)
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_outdoor_cool_autolearn]').value(1)
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_indoor_heat]').value(10)
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_indoor_cool]').value(10)
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_outdoor_heat]').value(2)
  $('.eqLogicAttr[data-l1key=configuration][data-l2key=coeff_outdoor_cool]').value(2)
  $('#div_alert').showAlert({ message: "{{Coefficient remis à zéro. Pensez bien à sauvegarder}}", level: 'success' })
})

$('.addAction').off('click').on('click', function() {
  addAction({}, $(this).attr('data-type'))
})

$('.addWindow').off('click').on('click', function() {
  addWindow({})
})

$('.addPresence').off('click').on('click', function() {
  addPresence({})
})

$('a[href="#configurePresence"]').off('shown.bs.tab').on('shown.bs.tab', function() {
  refreshPresenceModeSelects()
})

$('.addFailure').off('click').on('click', function() {
  addFailure({})
})

$('.addFailureActuator').off('click').on('click', function() {
  addFailureActuator({})
})

$('.eqLogicAttr[data-l1key=configuration][data-l2key=engine]').off('change').on('change', function() {
  $('.engine').hide()
  $('.' + $(this).value()).show()
  if ($('.eqLogicAttr[data-l1key=configuration][data-l2key=allow_mode]').value() != 'all' && $(this).value() == 'hysteresis') {
    $('.positiveHysteresis').show()
  }
})

$('.eqLogicAttr[data-l1key=configuration][data-l2key=allow_mode]').off('change').on('change', function() {
  if ($('.eqLogicAttr[data-l1key=configuration][data-l2key=engine]').value() == 'hysteresis' && $(this).value() != 'all') {
    $('.positiveHysteresis').show()
  }
  else {
    $('.positiveHysteresis').hide()
  }
})

$("body").off('click', '.listCmdInfoWindow').on('click', '.listCmdInfoWindow', function() {
  var el = $(this).closest('.form-group').find('.expressionAttr[data-l1key=cmd]')
  jeedom.cmd.getSelectModal({ cmd: { type: 'info', subtype: 'binary' } }, function(result) {
    el.value(result.human)
  })
})

$('.addMode').off('click').on('click', function() {
  bootbox.prompt("{{Nom du mode ?}}", function(result) {
    if (result !== null) {
      addMode({ name: result })
    }
  })
})

$("body").off('click', '.addModeAction').on('click', '.addModeAction', function() {
  addModeAction({}, $(this).closest('.mode').find('.div_modeAction'))
})

$("body").off('click', '.removeMode').on('click', '.removeMode', function() {
  var el = $(this)
  bootbox.confirm('{{Êtes-vous sûr de vouloir supprimer ce mode}} ?', function(result) {
    if (result) {
      el.closest('.mode').remove()
    }
  })
})

$('body').off('focusout', '.cmdAction.expressionAttr[data-l1key=cmd]').on('focusout', '.cmdAction.expressionAttr[data-l1key=cmd]', function(event) {
  var type = $(this).attr('data-type')
  var expression = $(this).closest('.' + type).getValues('.expressionAttr')
  var el = $(this)
  jeedom.cmd.displayActionOption($(this).value(), init(expression[0].options), function(html) {
    el.closest('.' + type).find('.actionOptions').html(html)
  })

})

$("body").off('click', '.bt_removeAction').on('click', '.bt_removeAction', function() {
  var type = $(this).attr('data-type')
  $(this).closest('.' + type).remove()
})

function saveEqLogic(_eqLogic) {
  if (!isset(_eqLogic.configuration)) {
    _eqLogic.configuration = {}
  }
  _eqLogic.configuration.heating = $('#div_heat .heat').getValues('.expressionAttr')
  _eqLogic.configuration.cooling = $('#div_cool .cool').getValues('.expressionAttr')
  _eqLogic.configuration.stoping = $('#div_stop .stop').getValues('.expressionAttr')
  _eqLogic.configuration.window = $('#div_window .window').getValues('.expressionAttr')
  _eqLogic.configuration.presence = $('#div_presence .presence').getValues('.expressionAttr')
  _eqLogic.configuration.failure = $('#div_failure .failure').getValues('.expressionAttr')
  _eqLogic.configuration.failureActuator = $('#div_failureActuator .failureActuator').getValues('.expressionAttr')
  _eqLogic.configuration.orderChange = $('#div_orderChange .orderChange').getValues('.expressionAttr')
  _eqLogic.configuration.existingMode = []
  $('#div_modes .mode').each(function() {
    var existingMode = $(this).getValues('.modeAttr')
    existingMode = existingMode[0]
    existingMode.actions = $(this).find('.modeAction').getValues('.expressionAttr')
    _eqLogic.configuration.existingMode.push(existingMode)
  })
  return _eqLogic
}

function printEqLogic(_eqLogic) {
  $('#div_heat').empty()
  $('#div_cool').empty()
  $('#div_stop').empty()
  $('#div_modes').empty()
  $('#div_window').empty()
  $('#div_presence').empty()
  $('#div_orderChange').empty()
  $('#div_failure').empty()
  $('#div_failureActuator').empty()
  printScheduling(_eqLogic)
  if (isset(_eqLogic.configuration)) {
    if (isset(_eqLogic.configuration.heating)) {
      for (var i in _eqLogic.configuration.heating) {
        addAction(_eqLogic.configuration.heating[i], 'heat')
      }
    }
    if (isset(_eqLogic.configuration.cooling)) {
      for (var i in _eqLogic.configuration.cooling) {
        addAction(_eqLogic.configuration.cooling[i], 'cool')
      }
    }
    if (isset(_eqLogic.configuration.stoping)) {
      for (var i in _eqLogic.configuration.stoping) {
        addAction(_eqLogic.configuration.stoping[i], 'stop')
      }
    }
    if (isset(_eqLogic.configuration.orderChange)) {
      for (var i in _eqLogic.configuration.orderChange) {
        addAction(_eqLogic.configuration.orderChange[i], 'orderChange')
      }
    }

    if (isset(_eqLogic.configuration.window)) {
      for (var i in _eqLogic.configuration.window) {
        addWindow(_eqLogic.configuration.window[i])
      }
    }
    if (isset(_eqLogic.configuration.presence)) {
      for (var i in _eqLogic.configuration.presence) {
        addPresence(_eqLogic.configuration.presence[i])
      }
    }
    if (isset(_eqLogic.configuration.existingMode)) {
      for (var i in _eqLogic.configuration.existingMode) {
        addMode(_eqLogic.configuration.existingMode[i])
      }
    }
    refreshPresenceModeSelects(_eqLogic.configuration)
    if (isset(_eqLogic.configuration.failure)) {
      for (var i in _eqLogic.configuration.failure) {
        addFailure(_eqLogic.configuration.failure[i])
      }
    }
    if (isset(_eqLogic.configuration.failureActuator)) {
      for (var i in _eqLogic.configuration.failureActuator) {
        addFailureActuator(_eqLogic.configuration.failureActuator[i])
      }
    }
  }
}

function printScheduling(_eqLogic) {
  $.ajax({
    type: 'POST',
    url: 'plugins/thermostat/core/ajax/thermostat.ajax.php',
    data: {
      action: 'getLinkCalendar',
      id: _eqLogic.id,
    },
    dataType: 'json',
    error: function(request, status, error) {
      handleAjaxError(request, status, error)
    },
    success: function(data) {
      if (data.state != 'ok') {
        $('#div_alert').showAlert({ message: data.result, level: 'danger' })
        return
      }
      $('#div_schedule').empty()
      if (data.result.length == 0) {
        $('#div_schedule').append('<div class="col-xs-10 col-xs-offset-1 alert alert-warning">{{Aucune programmation trouvée. Cliquer sur le bouton ci-après pour programmer le thermostat à l\'aide du}} <a class="btn btn-sm" href="index.php?v=d&m=calendar&p=calendar">{{plugin Agenda}}</a></div>')
      } else {
        var html = '<legend><i class="fas fa-external-link-alt"></i> {{Programmations du plugin Agenda liées au thermostat}} :</legend><hr>'
        for (var i in data.result) {
          var color = init(data.result[i].cmd_param.color, '#2980b9')
          if (data.result[i].cmd_param.transparent == 1) {
            color = 'transparent'
          }
          html += '<span class="label cursor" style="font-size:1.2em!important;margin-left:20px;background-color : ' + color + ';color : ' + init(data.result[i].cmd_param.text_color, 'black') + '">'
          html += '<a href="index.php?v=d&m=calendar&p=calendar&id=' + data.result[i].eqLogic_id + '&event_id=' + data.result[i].id + '" style="color : ' + init(data.result[i].cmd_param.text_color, 'black') + '">'

          const icon = data.result[i].cmd_param.icon ? data.result[i].cmd_param.icon + ' ' : ''
          if (data.result[i].cmd_param.eventName != '') {
            html += icon + data.result[i].cmd_param.eventName
          } else {
            html += icon + data.result[i].cmd_param.name
          }
          html += '</a></span><hr>'

        }
        $('#div_schedule').empty().append(html)
      }
    }
  })

}

function addMode(_mode) {
  if (init(_mode) == '') {
    return
  }
  var div = '<form class="form-horizontal mode">'
  div += '<fieldset>'
  div += '<legend>'
  div += '<span class="rename cursor">' + _mode.name + '</span>'

  div += '<label class="checkbox-inline" style="font-size:0.8em;margin-left:15px;"><input type="checkbox" class="modeAttr" data-l1key="isVisible" checked/>{{Visible}}</label>'
  div += ' <a class="btn btn-danger btn-xs removeMode pull-right"><i class="fas fa-minus-circle"></i> {{Supprimer mode}}</a> '
  div += ' <a class="btn btn-default btn-xs addModeAction pull-right"><i class="fas fa-plus-circle"></i> {{Ajouter action}}</a> '
  div += ' </legend>'
  div += '<input class="modeAttr" data-l1key="name"  style="display : none;" value="' + _mode.name + '"/>'
  div += ' <div class="div_modeAction">'
  div += ' </div>'
  div += '</fieldset> '
  div += '</form>'
  div += '<hr>'
  $('#div_modes').append(div)
  $('#div_modes .mode').last().setValues(_mode, '.modeAttr')
  if (isset(_mode.actions)) {
    for (var i in _mode.actions) {
      if (init(_mode.actions[i].cmd) != '') {
        addModeAction(_mode.actions[i], $('#div_modes .mode:last .div_modeAction'))
      }
    }
  }
  $("#div_modes .mode:last .div_modeAction").sortable({ axis: "y", cursor: "move", items: ".modeAction", placeholder: "ui-state-highlight", tolerance: "intersect", forcePlaceholderSize: true })
}

function addModeAction(_modeAction, _el) {
  var div = '<div class="modeAction">'
  div += '<div class="form-group ">'
  div += '<label class="col-sm-1 control-label">Action</label>'
  div += '<div class="col-sm-5">'
  div += '<div class="input-group">'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="modeAction"><i class="fas fa-minus-circle"></i></a>'
  div += '</span>'
  div += '<input class="expressionAttr form-control cmdAction" data-l1key="cmd" data-type="modeAction" />'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default listCmdAction roundedRight" data-type="modeAction"><i class="fas fa-list-alt"></i></a>'
  div += '</span>'
  div += '</div>'
  div += '</div>'
  div += '<div class="col-sm-5 actionOptions">'
  div += jeedom.cmd.displayActionOption(init(_modeAction.cmd, ''), _modeAction.options)
  div += '</div>'
  div += '</div>'
  _el.append(div)
  _el.find('.modeAction').last().setValues(_modeAction, '.expressionAttr')
}


function addAction(_action, _type) {
  var div = '<div class="' + _type + '">'
  div += '<div class="form-group ">'
  div += '<label class="col-sm-1 control-label">Action</label>'
  div += '<div class="col-sm-5">'
  div += '<div class="input-group">'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="' + _type + '"><i class="fas fa-minus-circle"></i></a>'
  div += '</span>'
  div += '<input class="expressionAttr form-control cmdAction" data-l1key="cmd" data-type="' + _type + '" />'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default listCmdAction roundedRight" data-type="' + _type + '"><i class="fas fa-list-alt"></i></a>'
  div += '</span>'
  div += '</div>'
  div += '</div>'
  div += '<div class="col-sm-5 actionOptions">'
  div += jeedom.cmd.displayActionOption(init(_action.cmd, ''), _action.options)
  div += '</div>'
  div += '</div>'
  $('#div_' + _type).append(div)
  $('#div_' + _type + ' .' + _type + '').last().setValues(_action, '.expressionAttr')
}


function addWindow(_info) {
  var div = '<div class="window">'
  div += '<div class="form-group ">'
  div += '<label class="col-sm-1 control-label">{{Ouvrant}}</label>'
  div += '<div class="col-sm-4">'
  div += '<div class="input-group">'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="window"><i class="fas fa-minus-circle"></i></a>'
  div += '</span>'
  div += '<input class="expressionAttr form-control cmdInfo" data-l1key="cmd" />'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default listCmdInfoWindow roundedRight"><i class="fas fa-list-alt"></i></a>'
  div += '</span>'
  div += '</div>'
  div += '</div>'
  div += '<label class="col-sm-2 control-label">{{Éteindre si ouvert plus de}} <sub>(min.)</sub></label>'
  div += '<div class="col-sm-1">'
  div += '<input class="expressionAttr form-control cmdInfo" data-l1key="stopTime" />'
  div += '</div>'
  div += '<label class="col-sm-2 control-label">{{Rallumer si fermé depuis}} <sub>(min.)</sub></label>'
  div += '<div class="col-sm-1">'
  div += '<input class="expressionAttr form-control cmdInfo" data-l1key="restartTime"/>'
  div += '</div>'
  div += '<div class="col-sm-1">'
  div += '<label class="checkbox-inline"><input type="checkbox" class="expressionAttr cmdInfo" data-l1key="invert"/>{{Inverser}}</label></span>'
  div += '</div>'
  div += '</div>'
  $('#div_window').append(div)
  $('#div_window .window').last().setValues(_info, '.expressionAttr')
}

function addPresence(_info) {
  var div = '<div class="presence">'
  div += '<div class="form-group">'
  div += '<label class="col-sm-1 control-label">{{Détecteur}}</label>'
  div += '<div class="col-sm-4">'
  div += '<div class="input-group">'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="presence"><i class="fas fa-minus-circle"></i></a>'
  div += '</span>'
  div += '<input class="expressionAttr form-control cmdInfo" data-l1key="cmd" />'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default listCmdInfoWindow roundedRight"><i class="fas fa-list-alt"></i></a>'
  div += '</span>'
  div += '</div>'
  div += '</div>'
  div += '<div class="col-sm-2">'
  div += '<label class="checkbox-inline"><input type="checkbox" class="expressionAttr cmdInfo" data-l1key="invert"/>{{Inverser}}</label>'
  div += ' <sup><i class="fas fa-question-circle tooltips" title="{{À cocher si le détecteur vaut 0 quand une présence est détectée}}"></i></sup>'
  div += '</div>'
  div += '</div>'
  div += '</div>'
  $('#div_presence').append(div)
  $('#div_presence .presence').last().setValues(_info, '.expressionAttr')
}

/* Remplit les listes de modes de l'onglet Présence avec les modes définis dans l'onglet Modes (même non sauvegardés) */
function refreshPresenceModeSelects(_configuration) {
  var names = []
  $('#div_modes .mode .modeAttr[data-l1key=name]').each(function() {
    var name = $(this).val()
    if (name != '' && names.indexOf(name) < 0) {
      names.push(name)
    }
  })
  $('.presenceModeSelect').each(function() {
    var select = $(this)
    var key = select.attr('data-l2key')
    var current = isset(_configuration) ? (isset(_configuration[key]) ? _configuration[key] : '') : select.val()
    current = (current === null || current === undefined) ? '' : String(current)
    select.empty()
    if (select.attr('data-type') == 'absent') {
      select.append($('<option>').val('').text('{{Aucun (détection désactivée)}}'))
      select.append($('<option>').val('off').text('{{Off}}'))
    } else {
      select.append($('<option>').val('').text('{{Mode précédent}}'))
    }
    for (var i in names) {
      select.append($('<option>').val(names[i]).text(names[i]))
    }
    if (current != '' && select.find('option').filter(function() { return $(this).val() == current }).length == 0) {
      select.append($('<option>').val(current).text(current + ' ({{mode introuvable}})'))
    }
    select.val(current)
  })
}

function addFailure(_info) {
  var div = '<div class="col-xs-12 failure">'
  div += '<div class="form-group ">'
  div += '<label class="col-sm-1 control-label">Action</label>'
  div += '<div class="col-sm-5">'
  div += '<div class="input-group">'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="failure"><i class="fas fa-minus-circle"></i></a>'
  div += '</span>'
  div += '<input class="expressionAttr form-control cmdAction" data-l1key="cmd" data-type="failure" />'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default listCmdAction roundedRight" data-type="failure"><i class="fas fa-list-alt"></i></a>'
  div += '</span>'
  div += '</div>'
  div += '</div>'
  div += '<div class="col-sm-5 actionOptions">'
  div += jeedom.cmd.displayActionOption(init(_info.cmd, ''), _info.options)
  div += '</div>'
  div += '</div>'
  $('#div_failure').append(div)
  $('#div_failure .failure').last().setValues(_info, '.expressionAttr')
}

function addFailureActuator(_info) {
  var div = '<div class="col-xs-12 failureActuator">'
  div += '<div class="form-group ">'
  div += '<label class="col-sm-1 control-label">Action</label>'
  div += '<div class="col-sm-5">'
  div += '<div class="input-group">'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="failureActuator"><i class="fas fa-minus-circle"></i></a>'
  div += '</span>'
  div += '<input class="expressionAttr form-control cmdAction" data-l1key="cmd" data-type="failureActuator" />'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default listCmdAction roundedRight" data-type="failureActuator"><i class="fas fa-list-alt"></i></a>'
  div += '</span>'
  div += '</div>'
  div += '</div>'
  div += '<div class="col-sm-5 actionOptions">'
  div += jeedom.cmd.displayActionOption(init(_info.cmd, ''), _info.options)
  div += '</div>'
  div += '</div>'
  $('#div_failureActuator').append(div)
  $('#div_failureActuator .failureActuator').last().setValues(_info, '.expressionAttr')
}
