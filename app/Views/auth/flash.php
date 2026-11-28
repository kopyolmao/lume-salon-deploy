<?php
$authError = session('error');
$authErrors = session('errors') ?? [];
$authSuccess = session('success');
?>
<?php if ($authError): ?>
    <div class="auth-alert" role="alert"><?= esc($authError) ?></div>
<?php elseif ($authErrors): ?>
    <div class="auth-alert" role="alert">
        <strong>Please check the following:</strong>
        <ul>
            <?php foreach ($authErrors as $message): ?>
                <li><?= esc($message) ?></li>
            <?php endforeach ?>
        </ul>
    </div>
<?php elseif ($authSuccess): ?>
    <div class="auth-alert auth-alert-success" role="status"><?= esc($authSuccess) ?></div>
<?php endif ?>
