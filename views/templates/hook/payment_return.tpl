<section id="redsys-payment-return">
  {if $order_state == $os_pending}
    <p class="alert alert-warning">Tu pago esta pendiente de confirmacion por el banco. Te avisaremos por email cuando se confirme.</p>
  {else}
    <p class="alert alert-success">Gracias! Tu pago se ha procesado correctamente. Referencia: <strong>{$order_reference}</strong>.</p>
  {/if}
</section>