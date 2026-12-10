<?php
/**
 * This partial view is loaded into a modal form and allows the connected user to change its password.
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @since   0.2.0
 */

$attributes = array('id' => 'target');
echo form_open('users/reset/' . $target_user_id, $attributes); ?>

<label for="password"><?php echo lang('users_reset_field_password'); ?></label>
<input type="password" name="password" id="password" required autocomplete="new-password" />
<div class="bx-form-actions">
  <button type="submit" class="btn btn-primary"><?php echo lang('users_reset_button_reset'); ?></button>
  <button type="button" class="btn btn-link" data-dismiss="modal"><?php echo lang('users_index_popup_password_button_cancel'); ?></button>
</div>
</form>