{* Panel Redsys en la ficha del pedido: PS 1.7.7+ / 8 / 9 (card Bootstrap 4) y PS < 1.7.7 (panel Bootstrap 3) *}
<div id="redsystpv-order" class="{if $rs_legacy}panel{else}card mt-2{/if}">
  <div class="{if $rs_legacy}panel-heading{else}card-header{/if}">
    <h3 class="card-header-title">
      <i class="material-icons">credit_card</i> Redsys TPV
    </h3>
  </div>
  <div class="{if $rs_legacy}panel-body{else}card-body{/if}">

    {if $rs_info}
      <table class="table table-sm mb-2">
        <tbody>
          <tr><td>Cobrado</td><td class="text-right"><strong>{$rs_paid_fmt|escape:'html':'UTF-8'}</strong></td></tr>
          <tr><td>Devuelto</td><td class="text-right">{$rs_refunded_fmt|escape:'html':'UTF-8'}</td></tr>
          <tr><td>Disponible para devolver</td><td class="text-right"><strong>{$rs_refundable_fmt|escape:'html':'UTF-8'}</strong></td></tr>
        </tbody>
      </table>

      {if $rs_info.refundable > 0}
        <div class="form-group">
          <label for="rs-refund-amount" class="form-control-label">Importe a devolver</label>
          <div class="input-group">
            <input type="text" id="rs-refund-amount" class="form-control" value="{$rs_refundable|escape:'html':'UTF-8'}" inputmode="decimal" autocomplete="off">
            <div class="input-group-append input-group-addon"><span class="input-group-text">{$rs_currency_sign|escape:'html':'UTF-8'}</span></div>
          </div>
          <small class="form-text text-muted">Devolución a la misma tarjeta / Bizum del cobro (Ds_Order {$rs_info.ds_order|escape:'html':'UTF-8'}).</small>
        </div>
        <div class="d-flex">
          <button type="button" class="btn btn-outline-secondary btn-sm mr-1" id="rs-refund-all">Total</button>
          <button type="button" class="btn btn-danger btn-sm" id="rs-refund-btn">
            <i class="material-icons">replay</i> Devolver en Redsys
          </button>
        </div>
        <div id="rs-refund-msg" class="mt-2"></div>
      {else}
        <div class="alert alert-info mb-0">El importe cobrado ya está devuelto por completo.</div>
      {/if}
    {else}
      <div class="alert alert-warning mb-2">No hay ningún cobro confirmado para este pedido.</div>
    {/if}

    <p class="mt-3 mb-1"><strong>Operaciones</strong></p>
    <table class="table table-sm">
      <thead><tr><th>Fecha</th><th>Importe</th><th>Estado</th><th>Auth</th></tr></thead>
      <tbody>
        {foreach from=$rs_txs item=t}
          <tr>
            <td><small>{$t.date_add|escape:'html':'UTF-8'}</small></td>
            <td>{$t.amount_fmt|escape:'html':'UTF-8'}{if $t.card_number}<br><small class="text-muted">****{$t.card_number|escape:'html':'UTF-8'}</small>{/if}</td>
            <td><span class="badge {if $t.ok}badge-success{else}badge-danger{/if}" title="{$t.ds_response|escape:'html':'UTF-8'}">{if $t.ok}OK{else}{$t.ds_response|escape:'html':'UTF-8'}{/if}</span></td>
            <td><small>{$t.auth_code|escape:'html':'UTF-8'}</small></td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    {if $rs_refunds}
      <p class="mt-2 mb-1"><strong>Devoluciones</strong></p>
      <table class="table table-sm mb-0">
        <thead><tr><th>Fecha</th><th>Importe</th><th>Estado</th></tr></thead>
        <tbody>
          {foreach from=$rs_refunds item=r}
            <tr>
              <td><small>{$r.date_add|escape:'html':'UTF-8'}</small></td>
              <td>{$r.amount_fmt|escape:'html':'UTF-8'}</td>
              <td>{if $r.success}<span class="badge badge-success">OK {$r.auth_code|escape:'html':'UTF-8'}</span>{else}<span class="badge badge-danger">Error</span>{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
  </div>
</div>

{if $rs_info && $rs_info.refundable > 0}
<script>
(function () {
  var btn = document.getElementById('rs-refund-btn');
  var all = document.getElementById('rs-refund-all');
  var input = document.getElementById('rs-refund-amount');
  var msg = document.getElementById('rs-refund-msg');
  var max = '{$rs_refundable|escape:'javascript':'UTF-8'}';
  var url = '{$rs_ajax_url|escape:'javascript':'UTF-8' nofilter}';
  if (!btn) { return; }
  all.addEventListener('click', function () { input.value = max; });
  btn.addEventListener('click', function () {
    var amount = (input.value || '').replace(',', '.').trim();
    var n = parseFloat(amount);
    if (!n || n <= 0 || n > parseFloat(max)) {
      msg.innerHTML = '<div class="alert alert-danger">Importe no válido (máximo ' + max + ').</div>';
      return;
    }
    if (!confirm('¿Devolver ' + n.toFixed(2) + ' a la tarjeta del cliente? Esta operación no se puede deshacer.')) { return; }
    btn.disabled = true; all.disabled = true;
    msg.innerHTML = '<div class="alert alert-info">Enviando devolución a Redsys...</div>';
    var fd = new FormData();
    fd.append('id_order', '{$rs_id_order}');
    fd.append('amount', n.toFixed(2));
    fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var div = document.createElement('div');
        div.className = 'alert ' + (res.success ? 'alert-success' : 'alert-danger');
        div.textContent = res.message || 'Respuesta desconocida';
        msg.innerHTML = ''; msg.appendChild(div);
        if (res.success) { setTimeout(function () { window.location.reload(); }, 1500); }
        else { btn.disabled = false; all.disabled = false; }
      })
      .catch(function () {
        msg.innerHTML = '<div class="alert alert-danger">Error de comunicación. Revisa el historial antes de reintentar.</div>';
        btn.disabled = false; all.disabled = false;
      });
  });
})();
</script>
{/if}
