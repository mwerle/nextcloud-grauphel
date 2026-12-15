<?php style('grauphel', 'grauphel'); ?>
<?php script('grauphel', 'grauphel-cm6'); ?>

<?php echo $_['appNavigation']; ?>

<div id="app-content" class="content">
 <div id="searchresults" class="hidden"></div>

 <div id="grauphel-note-container"
      data-guid="<?php p($_['note']->guid); ?>"
      data-save-url="<?php p($_['urlGen']->linkToRoute('grauphel.gui.noteSave', array('guid' => $_['note']->guid))); ?>"
      data-delete-url="<?php p($_['urlGen']->linkToRoute('grauphel.gui.noteDelete', array('guid' => $_['note']->guid))); ?>"
      data-markdown="<?php p($_['markdown']); ?>"
      data-all-notes="<?php p(json_encode($_['allNotes'])); ?>"
      data-all-notebooks="<?php p(json_encode($_['allNotebooks'])); ?>"
      data-active-notebooks="<?php p(json_encode($_['noteNotebooks'])); ?>">

  <div class="actions">
   <button type="button" id="grauphel-btn-edit" class="button primary">Edit</button>
   <button type="button" id="grauphel-btn-save" class="button primary hidden">Save</button>
   <button type="button" id="grauphel-btn-cancel" class="button hidden">Cancel</button>
   <button type="button" id="grauphel-btn-delete" class="button">Delete</button>

   <span class="grauphel-export-links">
    <a class="button" href="<?php p($_['links']['html']); ?>">HTML</a>
    <a class="button" href="<?php p($_['links']['text']); ?>">Text</a>
    <a class="button" href="<?php p($_['links']['json']); ?>">JSON</a>
    <a class="button" href="<?php p($_['links']['xml']); ?>">XML</a>
   </span>
  </div>

  <div id="grauphel-notebooks-bar" class="grauphel-notebooks-bar">
   <span class="muted">Notebooks:</span>
   <span id="grauphel-notebooks-readonly">
    <?php echo empty($_['noteNotebooks']) ? '<em>None</em>' : p(implode(', ', $_['noteNotebooks'])); ?>
   </span>
   <div id="grauphel-notebooks-editor" class="hidden">
    <div id="grauphel-notebook-checkboxes"></div>
    <input type="text" id="grauphel-new-notebook-input" placeholder="Add notebook + Enter" />
   </div>
  </div>

  <div id="grauphel-view-pane">
   <h1 id="grauphel-note-title"><?php echo $_['note']->title; ?></h1>
   <p class="muted">
    Last modified:
    <span id="grauphel-last-modified">
     <?php p($_['date']->formatDate(strtotime($_['note']->{'last-change-date'}))); ?>
    </span>
   </p>
   <div id="grauphel-note-html" class="note-content">
    <?php echo $_['note-content']; ?>
   </div>
  </div>

  <div id="grauphel-edit-pane" class="hidden">
   <div id="grauphel-cm-mount"></div>
  </div>
 </div>
</div>
