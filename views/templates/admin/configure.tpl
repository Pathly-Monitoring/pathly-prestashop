{**
 * Pathly for PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Pathly <https://pathlyhq.com>
 * @copyright Pathly
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *}
<div class="pathly-settings">
  <div class="panel">
    <div class="panel-heading"><i class="icon-plug"></i> {l s='Pathly account' mod='pathly'}</div>
    {if $pathly.configured}
      <p>
        {l s='Connected to' mod='pathly'} <strong>{$pathly.organization|escape:'htmlall':'UTF-8'}</strong>.
        {l s='API key ending with' mod='pathly'} <code>…{$pathly.keyHint|escape:'htmlall':'UTF-8'}</code>
      </p>
      {if $pathly.verified}
        <p class="text-success">{l s='Pathly confirmed that this shop is yours.' mod='pathly'}</p>
      {elseif $pathly.verifyPending}
        <p class="help-block">{l s='A verification tag is in your shop. Pathly confirms that the shop is yours within a few minutes.' mod='pathly'}</p>
      {/if}
      <form method="post" action="{$pathly.action|escape:'htmlall':'UTF-8'}">
        <input type="hidden" name="pathly_token" value="{$pathly.token|escape:'htmlall':'UTF-8'}">
        <input type="hidden" name="pathly_action" value="disconnect">
        <button type="submit" name="submitPathly" class="btn btn-default">{l s='Delete the key from this shop' mod='pathly'}</button>
      </form>
    {else}
      <p>{l s='Pathly, the AI testing agent, tests your shop like a customer would: the site answers, the cart and the checkout work up to the payment page. Again after each update.' mod='pathly'}</p>
      <p>{l s='7, 19 or 49 € excl. VAT per month and per test. Free for 14 days.' mod='pathly'}</p>
      <p>
        <a class="btn btn-primary" href="{$pathly.signupUrl|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">{l s='Try free for 14 days' mod='pathly'}</a>
      </p>
      <p class="help-block">{l s='Then create an API key in Pathly, under Settings then API keys, and paste it below. Tick these permissions:' mod='pathly'}
        <code>org:read scenarios:read scenarios:write runs:read runs:trigger assistant:run assistant:save status:read status:write sites:verify deploys:write</code>
      </p>
      <form method="post" action="{$pathly.action|escape:'htmlall':'UTF-8'}" class="form-inline" autocomplete="off">
        <input type="hidden" name="pathly_token" value="{$pathly.token|escape:'htmlall':'UTF-8'}">
        <input type="hidden" name="pathly_action" value="save_key">
        <label for="pathly_api_key">{l s='API key' mod='pathly'}</label>
        <input type="password" id="pathly_api_key" name="pathly_api_key" class="form-control" placeholder="sp_…" autocomplete="off" required>
        <button type="submit" name="submitPathly" class="btn btn-primary">{l s='Connect' mod='pathly'}</button>
      </form>
      <p class="help-block">{l s='Nothing is sent to Pathly before you connect. Then only the address of the shop, the versions of PrestaShop and of this module, and the name of a module or theme you update are sent. No customer data, no order.' mod='pathly'}</p>
      <p class="help-block">{l s='When you connect, the module adds a small verification tag in your shop pages, invisible to visitors: it proves to Pathly that the shop is yours.' mod='pathly'}</p>
    {/if}
  </div>

  {if $pathly.configured}
    <div class="panel">
      <div class="panel-heading"><i class="icon-signal"></i> {l s='Your shop answers' mod='pathly'}</div>
      {if $pathly.pingUrl}
        <p>{l s='Pathly checks every 5 minutes that your shop answers:' mod='pathly'} <code>{$pathly.shopUrl|escape:'htmlall':'UTF-8'}</code></p>
        <a href="{$pathly.pingUrl|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">{l s='See the results in Pathly' mod='pathly'}</a>
      {else}
        <p>{l s='This check is not set up yet. Connect the key again to create it.' mod='pathly'}</p>
      {/if}
    </div>

    <div class="panel">
      <div class="panel-heading"><i class="icon-shopping-cart"></i> {l s='Your cart and checkout' mod='pathly'}</div>
      {if $pathly.flowUrl}
        <p>{l s='The test of your cart is active. Pathly replays it by itself after each update of PrestaShop, of a module or of the theme.' mod='pathly'}</p>
        <a href="{$pathly.flowUrl|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">{l s='See the results in Pathly' mod='pathly'}</a>
      {else}
        {if $pathly.lumiError}
          <div class="alert alert-warning">{$pathly.lumiError|escape:'htmlall':'UTF-8'}</div>
        {/if}
        {if !$pathly.lumi}
          <p>{l s='Pathly recognises PrestaShop and prepares the test of your cart: add a product to the cart, then go up to the payment page. It never pays, never sends a form and only types test values. You choose the test before it is saved.' mod='pathly'}</p>
          <p class="help-block">{l s='Each test creates a test cart. It can trigger your abandoned-cart reminders.' mod='pathly'}</p>
          <form method="post" action="{$pathly.action|escape:'htmlall':'UTF-8'}">
            <input type="hidden" name="pathly_token" value="{$pathly.token|escape:'htmlall':'UTF-8'}">
            <input type="hidden" name="pathly_action" value="lumi">
            <div class="checkbox">
              <label><input type="checkbox" name="pathly_confirm_owner" value="1" required> {l s='I manage this shop and allow Pathly to browse it.' mod='pathly'}</label>
            </div>
            <button type="submit" name="submitPathly" class="btn btn-primary">{l s='Let Pathly prepare the test of your cart' mod='pathly'}</button>
          </form>
        {elseif $pathly.lumi.state == 'running'}
          <p class="pathly-running" data-pathly-refresh="10" data-pathly-url="{$pathly.action|escape:'htmlall':'UTF-8'}">{l s='Pathly is visiting your shop and tries each test before showing it. This takes about two minutes. This page refreshes by itself.' mod='pathly'}</p>
        {elseif $pathly.lumi.state == 'proposals'}
          <p>{l s='Pathly tried these tests with success. Choose the one to keep:' mod='pathly'}</p>
          {foreach from=$pathly.lumi.proposals item=proposal}
            <form method="post" action="{$pathly.action|escape:'htmlall':'UTF-8'}" class="pathly-proposal">
              <input type="hidden" name="pathly_token" value="{$pathly.token|escape:'htmlall':'UTF-8'}">
              <input type="hidden" name="pathly_action" value="validate">
              <input type="hidden" name="pathly_index" value="{$proposal.index|intval}">
              <strong>
                {if $proposal.kind == 'cart'}{l s='Checkout' mod='pathly'}{elseif $proposal.kind == 'login'}{l s='Login' mod='pathly'}{elseif $proposal.kind == 'contact'}{l s='Contact form' mod='pathly'}{else}{l s='Other journey' mod='pathly'}{/if}
              </strong>
              · {$proposal.steps|intval} {l s='steps' mod='pathly'}
              {if $proposal.stoppedBefore}· {l s='stops before' mod='pathly'} « {$proposal.stoppedBefore|escape:'htmlall':'UTF-8'} »{/if}
              <button type="submit" name="submitPathly" class="btn btn-primary">{l s='Keep this test' mod='pathly'}</button>
            </form>
          {/foreach}
        {else}
          <div class="alert alert-warning">{l s='Pathly could not prepare a test on this shop. You can try again, or record the test yourself in Pathly.' mod='pathly'}</div>
          <form method="post" action="{$pathly.action|escape:'htmlall':'UTF-8'}">
            <input type="hidden" name="pathly_token" value="{$pathly.token|escape:'htmlall':'UTF-8'}">
            <input type="hidden" name="pathly_action" value="cancel_trial">
            <button type="submit" name="submitPathly" class="btn btn-default">{l s='Start again' mod='pathly'}</button>
          </form>
        {/if}
      {/if}
    </div>

    <div class="panel">
      <div class="panel-heading"><i class="icon-refresh"></i> {l s='After an update' mod='pathly'}</div>
      <p>{l s='Pathly notices updates of modules and of the theme by itself. Updated something else, or changed a setting? Tell Pathly: it replays your tests at once.' mod='pathly'}</p>
      <form method="post" action="{$pathly.action|escape:'htmlall':'UTF-8'}">
        <input type="hidden" name="pathly_token" value="{$pathly.token|escape:'htmlall':'UTF-8'}">
        <input type="hidden" name="pathly_action" value="deploy_signal">
        <button type="submit" name="submitPathly" class="btn btn-primary">{l s='I just updated my shop' mod='pathly'}</button>
      </form>
    </div>

    <div class="panel">
      <div class="panel-heading"><i class="icon-certificate"></i> {l s='Availability badge' mod='pathly'}</div>
      <p>{l s='A small badge in the footer of your shop links to your public status page. Visitors\' browsers load the badge image from pathlyhq.com.' mod='pathly'}</p>
      <form method="post" action="{$pathly.action|escape:'htmlall':'UTF-8'}">
        <input type="hidden" name="pathly_token" value="{$pathly.token|escape:'htmlall':'UTF-8'}">
        {if $pathly.badgeEnabled}
          <input type="hidden" name="pathly_action" value="badge_off">
          <button type="submit" name="submitPathly" class="btn btn-default">{l s='Hide the badge' mod='pathly'}</button>
        {else}
          <input type="hidden" name="pathly_action" value="badge_on">
          <button type="submit" name="submitPathly" class="btn btn-default">{l s='Show the badge' mod='pathly'}</button>
        {/if}
      </form>
    </div>
  {/if}
</div>
<script src="{$pathly.jsUrl|escape:'htmlall':'UTF-8'}"></script>
