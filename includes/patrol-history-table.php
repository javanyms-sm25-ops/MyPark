<?php
$locations=array_column(MyParkData::$records['lots'],'name','id');
$names=array_column(MyParkData::$records['users'],'name','id');
$dutyByStaff=array_column(patrol_duty($db,$now),null,'staff_id');
$staffView=me()['role']==='staff';
?>
<?php if (!$history): ?>
<div class="patrol-empty">
  <span class="patrol-empty-icon" aria-hidden="true"><svg class="patrol-icon" viewBox="0 0 24 24"><path d="M8 4H5v16h14V4h-3M8 3h8v4H8zM8 11h8m-8 4h5"/></svg></span>
  <h3><?= $staffView?'No patrol history yet':'No patrols match these filters' ?></h3>
  <p><?= $staffView?'After your first patrol, you can find its duration, inspections and any recorded route here.':'Choose a different date range, staff member or parking location.' ?></p>
</div>
<?php else: ?>
<div class="patrol-table" role="region" aria-label="Patrol records" tabindex="0">
  <table><thead><tr><?php if (!$staffView): ?><th scope="col">Staff</th><?php endif; ?><th scope="col">Location and start time</th><th scope="col">Status</th><th scope="col">Duration</th><th scope="col">Estimated distance</th><th scope="col">Inspections</th><th scope="col">Route</th></tr></thead><tbody>
  <?php foreach ($history as $entry):
    $info=patrol_payload($entry,$dutyByStaff[$entry['staff_id']]??null,$now);
    $path=$staffView?'staff/patrol.php':'admin/patrol.php';
    $params=($staffView?[]:$filters)+['patrol'=>$entry['id']];
    ?>
    <tr>
      <?php if (!$staffView): ?><th scope="row"><?= e($names[$entry['staff_id']]??'Former staff') ?></th><?php endif; ?>
      <td><?= e($locations[$entry['lot_id']]??'Archived location') ?><small><?= e(date('j M Y, H:i',$entry['started_at'])) ?> MYT</small></td>
      <td><span class="patrol-badge" data-tone="<?= $info['sharing']?'success':($info['state']==='paused'?'warning':'neutral') ?>"><?= e($info['sharing']?'Sharing location':ucfirst($info['state'])) ?></span><?php if ($info['simulated']): ?><small>Simulated</small><?php endif; ?></td>
      <td><?= e(patrol_duration($info['seconds'])) ?></td>
      <td><?= e($entry['metres']>0?$info['metres'].' m':'—') ?></td>
      <td><?= e($entry['inspections']) ?></td>
      <td><a<?= $staffView ? '' : ' class="btn btn-secondary patrol-route-link"' ?> href="<?= e($path.'?'.http_build_query($params).'#patrol-route') ?>">View details</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
