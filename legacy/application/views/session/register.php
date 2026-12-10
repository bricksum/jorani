<?php
/**
 * bricksum: the registration a person completes after their first SSO sign-in.
 * Every value printed here is escaped; the e-mail is shown, never posted.
 */
?>
<div class="row" style="margin-top: 40px;">
    <div class="span3">&nbsp;</div>
    <div class="span6" style="padding: 20px; border: 1px #e4e4e4 solid; border-radius: 4px; background-color: #fff;">
        <h2><?php echo html_escape($title); ?></h2>
        <p><?php echo html_escape(lang('session_register_intro') ?: 'This is your first sign-in. Fill in the form to finish.'); ?></p>

        <?php echo $flash_partial_view; ?>
        <?php echo validation_errors(); ?>
        <?php if ($date_error) { ?>
            <p><?php echo html_escape(lang('session_register_date_error') ?: 'The hiring date is not a valid date.'); ?></p>
        <?php } ?>

        <?php echo form_open('session/register', ['id' => 'registerForm']); ?>

        <label><?php echo html_escape(lang('session_register_field_email') ?: 'E-mail'); ?></label>
        <input type="text" value="<?php echo html_escape($email); ?>" disabled />

        <label for="firstname"><?php echo html_escape(lang('users_create_field_firstname')); ?></label>
        <input type="text" name="firstname" id="firstname" maxlength="64" required
            value="<?php echo set_value('firstname', $default_firstname); ?>" />

        <label for="lastname"><?php echo html_escape(lang('users_create_field_lastname')); ?></label>
        <input type="text" name="lastname" id="lastname" maxlength="64" required
            value="<?php echo set_value('lastname', $default_lastname); ?>" />

        <label for="entity"><?php echo html_escape(lang('users_create_field_entity')); ?></label>
        <select name="entity" id="entity" required>
            <?php foreach ($entities as $entity) { ?>
                <option value="<?php echo (int) $entity->id; ?>" <?php echo set_select('entity', (string) (int) $entity->id); ?>>
                    <?php echo html_escape($entity->name); ?></option>
            <?php } ?>
        </select>

        <label for="position"><?php echo html_escape(lang('users_create_field_position')); ?></label>
        <select name="position" id="position" required>
            <?php foreach ($positions as $position) { ?>
                <option value="<?php echo (int) $position['id']; ?>" <?php echo set_select('position', (string) (int) $position['id']); ?>>
                    <?php echo html_escape($position['name']); ?></option>
            <?php } ?>
        </select>

        <label for="datehired"><?php echo html_escape(lang('users_create_field_hired')); ?></label>
        <input type="date" name="datehired" id="datehired" required value="<?php echo set_value('datehired'); ?>" />

        <br /><br />
        <button type="submit" class="btn btn-primary"><i class="mdi mdi-check"></i>&nbsp;<?php
            echo html_escape(lang('session_register_button') ?: 'Finish'); ?></button>
        <a href="<?php echo base_url(); ?>session/register/cancel" class="btn btn-danger"><i class="mdi mdi-close"></i>&nbsp;<?php
            echo html_escape(lang('session_register_cancel') ?: 'Cancel'); ?></a>
        </form>
    </div>
</div>
