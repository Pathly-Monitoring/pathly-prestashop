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
<section id="pathly-dashboard" class="panel widget pathly-widget">
  <header class="panel-heading"><i class="icon-signal"></i> {l s='Pathly, the AI testing agent' mod='pathly'}</header>
  {if !$pathly.configured}
    <p>{l s='Know before your customers when your shop or your cart breaks.' mod='pathly'}</p>
    <p class="text-muted">{l s='7, 19 or 49 € excl. VAT per month and per test. Free for 14 days.' mod='pathly'}</p>
    <p>
      <a class="btn btn-primary" href="{$pathly_signup_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">{l s='Try free for 14 days' mod='pathly'}</a>
      <a class="btn btn-default" href="{$pathly_settings_url|escape:'htmlall':'UTF-8'}">{l s='Connect the module' mod='pathly'}</a>
    </p>
  {elseif $pathly.keyRejected}
    <div class="alert alert-danger">{l s='Pathly refused the API key of this shop.' mod='pathly'} <a href="{$pathly_settings_url|escape:'htmlall':'UTF-8'}">{l s='Open the settings' mod='pathly'}</a></div>
  {elseif $pathly.unreachable}
    <div class="alert alert-warning">{l s='Pathly cannot be reached for now. The widget will try again on the next visit.' mod='pathly'}</div>
  {else}
    {if $pathly.summary}
      <p class="pathly-headline {if $pathly.summary.ok}pathly-headline-ok{else}pathly-headline-fail{/if}">
        <span class="pathly-dot" aria-hidden="true"></span> {$pathly.summary.headline|escape:'htmlall':'UTF-8'}
      </p>
      {if $pathly.summary.passed}
        <p class="pathly-passed">{$pathly.summary.passed|escape:'htmlall':'UTF-8'}</p>
      {/if}
      {if !$pathly.summary.ok}
        <ul class="pathly-problems">
          {foreach from=$pathly.summary.problems item=problem}
            {if $problem.title}<li>{$problem.title|escape:'htmlall':'UTF-8'}</li>{/if}
          {/foreach}
        </ul>
      {/if}
      {if $pathly.summary.proposals}
        <p class="pathly-proposals-title"><strong>{l s='Pathly suggests:' mod='pathly'}</strong></p>
        <ul class="pathly-proposals">
          {foreach from=$pathly.summary.proposals item=proposal}
            <li><a href="{$proposal.url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">{$proposal.title|escape:'htmlall':'UTF-8'}</a></li>
          {/foreach}
        </ul>
      {/if}
    {/if}
    {if $pathly.lastFailure}
      <div class="pathly-failure">
        <p><strong>{l s='Last failure:' mod='pathly'}</strong> {$pathly.lastFailure.at|escape:'htmlall':'UTF-8'}
          {if $pathly.lastFailure.message}<br><span class="text-muted">{$pathly.lastFailure.message|escape:'htmlall':'UTF-8'}</span>{/if}
        </p>
        {if $pathly.lastFailure.screenshotUrl}
          <a href="{$pathly.lastFailure.screenshotUrl|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">
            <img src="{$pathly.lastFailure.screenshotUrl|escape:'htmlall':'UTF-8'}" alt="{l s='Screenshot of the failing step' mod='pathly'}" class="pathly-shot" loading="lazy">
          </a>
        {/if}
      </div>
    {/if}
    {if !$pathly.flow}
      <p><a href="{$pathly_settings_url|escape:'htmlall':'UTF-8'}">{l s='Let Pathly prepare the test of your cart' mod='pathly'}</a></p>
    {/if}
    <form method="post" action="{$pathly_settings_url|escape:'htmlall':'UTF-8'}" class="pathly-deploy">
      <input type="hidden" name="pathly_token" value="{$pathly_token|escape:'htmlall':'UTF-8'}">
      <input type="hidden" name="pathly_action" value="deploy_signal">
      <button type="submit" name="submitPathly" class="btn btn-default">{l s='I just updated my shop' mod='pathly'}</button>
    </form>
    {if $pathly.lastReplay}
      <p class="text-muted">{l s='Tests replayed after an update:' mod='pathly'} {$pathly.lastReplay.at|escape:'htmlall':'UTF-8'} ({$pathly.lastReplay.reason|escape:'htmlall':'UTF-8'})</p>
    {/if}
    {if $pathly.account}
      <p class="pathly-plan">
        {l s='Plan' mod='pathly'} <strong>{$pathly.account.plan|escape:'htmlall':'UTF-8'}</strong>
        · <a href="{$pathly.account.billingUrl|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">{l s='Change plan' mod='pathly'}</a>
      </p>
    {/if}
  {/if}
</section>
