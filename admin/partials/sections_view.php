<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

$listSelected = $activeSectionsTab !== 'create';
?>
<div class="sections-workspace">
  <header class="sections-page-heading">
    <span class="badge sections-access-badge"><?= e($securityLevel) ?></span>
  </header>
  <?php if ($error !== ''): ?><div class="alert error sections-page-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <nav class="sections-tabs" role="tablist" aria-label="Course section tasks">
    <button type="button" id="sections-tab-list" role="tab" aria-controls="sections-panel-list" aria-selected="<?= $listSelected ? 'true' : 'false' ?>" tabindex="<?= $listSelected ? '0' : '-1' ?>" class="<?= $listSelected ? 'active' : '' ?>" data-sections-tab="list"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/></svg>Section List</button>
    <?php if ($isFullAccess): ?><button type="button" id="sections-tab-create" role="tab" aria-controls="sections-panel-create" aria-selected="<?= !$listSelected ? 'true' : 'false' ?>" tabindex="<?= !$listSelected ? '0' : '-1' ?>" class="<?= !$listSelected ? 'active' : '' ?>" data-sections-tab="create"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Create Section</button><?php endif; ?>
  </nav>
  <section class="sections-tab-panel" id="sections-panel-list" role="tabpanel" aria-labelledby="sections-tab-list" <?= $listSelected ? '' : 'hidden' ?>>
    <?php require __DIR__ . '/sections_header.php'; ?>
    <?php require __DIR__ . '/sections_table.php'; ?>
  </section>
  <?php if ($isFullAccess): ?>
  <section class="sections-tab-panel" id="sections-panel-create" role="tabpanel" aria-labelledby="sections-tab-create" <?= !$listSelected ? '' : 'hidden' ?>>
    <?php $editSection = null; $editCRN = null; require __DIR__ . '/sections_form.php'; ?>
  </section>
  <?php endif; ?>
</div>
<script>
(function(){
 const tabs=[...document.querySelectorAll('[data-sections-tab]')];
 const panels={list:document.getElementById('sections-panel-list'),create:document.getElementById('sections-panel-create')};
 function activate(name,focus=false){tabs.forEach((tab,index)=>{const active=tab.dataset.sectionsTab===name;tab.setAttribute('aria-selected',String(active));tab.tabIndex=active?0:-1;tab.classList.toggle('active',active);if(active&&focus)tab.focus();});Object.entries(panels).forEach(([key,panel])=>{if(panel)panel.hidden=key!==name;});}
 tabs.forEach((tab,index)=>{tab.addEventListener('click',()=>activate(tab.dataset.sectionsTab));tab.addEventListener('keydown',event=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;event.preventDefault();const next=event.key==='Home'?0:event.key==='End'?tabs.length-1:(index+(event.key==='ArrowRight'?1:tabs.length-1))%tabs.length;activate(tabs[next].dataset.sectionsTab,true);});});
})();
</script>
