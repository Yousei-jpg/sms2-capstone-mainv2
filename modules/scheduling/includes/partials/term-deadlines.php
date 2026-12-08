<?php
/**
 * Read-only "Term deadlines" card. Uses $deadlines (schedTermDeadlines()).
 * Set $hideOwner = true to leave out the Owner column.
 */
$hideOwner = $hideOwner ?? false;
?>
<section class="card sched-card h-100" aria-labelledby="sched-deadlines-h">
    <div class="card-body">
        <div class="sched-card-head">
            <h2 id="sched-deadlines-h"><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?> Term deadlines</h2>
        </div>
        <div class="table-responsive">
            <table class="table sched-table submodule-table">
                <thead>
                    <tr>
                        <th scope="col">Phase</th>
                        <?php if (!$hideOwner): ?><th scope="col">Owner</th><?php endif; ?>
                        <th scope="col">Deadline</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($deadlines as $d): ?>
                        <tr>
                            <th scope="row" class="sched-code"><?= e($d['phase']) ?></th>
                            <?php if (!$hideOwner): ?><td><?= e($d['owner']) ?></td><?php endif; ?>
                            <td><?= $d['due_date'] === '' ? '<span class="text-muted">Not set</span>' : e(schedShortDate($d['due_date'])) ?></td>
                            <td><?= schedStatusBadge($d['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
