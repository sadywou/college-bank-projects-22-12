<?php

declare(strict_types=1);

/**
 * Форма проекта для создания и редактирования (общий partial).
 *
 * @var array{name: string, description: string} $form
 * @var array<string, string> $errors
 * @var string $submitLabel
 * @var string $cancelUrl
 * @var string $formAction
 */
?>
<form class="panel form" method="post" action="<?= e($formAction) ?>" novalidate>
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <?php if ($errors): ?>
        <div class="flash flash--err" role="alert">
            <span>Проверьте отмеченные поля и отправьте форму снова.</span>
        </div>
    <?php endif; ?>

    <div class="field<?= isset($errors['name']) ? ' field--invalid' : '' ?>">
        <label for="name">Название проекта <span class="req">*</span></label>
        <input id="name" name="name" type="text" maxlength="150" required
               value="<?= e($form['name']) ?>"
               placeholder="Например, Электронный журнал колледжа"
               aria-describedby="name-hint<?= isset($errors['name']) ? ' name-error' : '' ?>"
               <?= isset($errors['name']) ? 'aria-invalid="true"' : '' ?>>
        <p class="hint" id="name-hint">От 2 до 150 символов.</p>
        <?php if (isset($errors['name'])): ?>
            <p class="error" id="name-error"><?= e($errors['name']) ?></p>
        <?php endif; ?>
    </div>

    <div class="field<?= isset($errors['description']) ? ' field--invalid' : '' ?>">
        <label for="description">Описание</label>
        <textarea id="description" name="description" rows="6" maxlength="2000"
                  placeholder="Кратко опишите назначение проекта"
                  aria-describedby="description-hint<?= isset($errors['description']) ? ' description-error' : '' ?>"
                  <?= isset($errors['description']) ? 'aria-invalid="true"' : '' ?>><?= e($form['description']) ?></textarea>
        <p class="hint" id="description-hint">
            Необязательно &middot; не более 2000 символов &middot; введено <?= mb_strlen($form['description']) ?>.
        </p>
        <?php if (isset($errors['description'])): ?>
            <p class="error" id="description-error"><?= e($errors['description']) ?></p>
        <?php endif; ?>
    </div>

    <div class="form-actions">
        <button class="btn btn--primary" type="submit"><?= e($submitLabel) ?></button>
        <a class="btn btn--ghost" href="<?= e($cancelUrl) ?>">Отмена</a>
    </div>
</form>
