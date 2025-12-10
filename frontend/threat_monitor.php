<?php
$apiUrl = "http://34.130.171.100:5000/threat/events?limit=50";
$json = file_get_contents($apiUrl);
$data = json_decode($json, true);
?>
<table>
  <tr>
    <th>Time</th><th>Host</th><th>Jail</th><th>IP</th><th>Action</th>
  </tr>
  <?php foreach ($data['events'] as $ev): ?>
  <tr>
    <td><?= htmlspecialchars($ev['event_time']) ?></td>
    <td><?= htmlspecialchars($ev['source_host']) ?></td>
    <td><?= htmlspecialchars($ev['jail']) ?></td>
    <td><?= htmlspecialchars($ev['ip']) ?></td>
    <td><?= htmlspecialchars($ev['action']) ?></td>
  </tr>
  <?php endforeach; ?>
</table>

