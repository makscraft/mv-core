MVobject.fileManagerAjaxPath = MVobject.adminPanelPath + '?ajax=filemanager';

$(document).ready(function()
{
	/* Filemanager section */

	$('#filemanager-form a.action-delete').on('click', function()
	{
		let data = $(this).attr('data');

		if(!data)
			return;

		$('#filemanager-delete-any input[name="target"]').val(data);
		
		let target = $(this).parents('tr').find('td.name a').text();
		let message = $(this).hasClass('is-file') ? 'delete_file' : 'delete_folder';
		message = MVobject.locale(message, {name: target})

		$.modalWindow.open(message, {form: $('#filemanager-delete-any')});
	});

	/* Deployment section */

	$('#run-current-deploy').on('click', function()
	{
		let message = 'Do you really want to copy the files with current update and run the migrations listed?';		
		let hash = $(this).attr('data');

		$.modalWindow.open(message, {cancel_text: 'Cancel', event: function()
		{
			$('#custom-modal-window div.buttons').addClass('loader');
			$('#deploy-action-buttons input[name="deploy_action"]').val('run-deploy');
			$('#deploy-action-buttons input[name="deploy_token"]').val(hash).parent().submit();
		}});
	});

	$('div.backups-list > div button').on('click', function()
	{
		let message = "Do you really want to delete '" + $(this).parent().find('div.name').text() +"'?";
		let hash = $(this).attr('data');

		$.modalWindow.open(message, {cancel_text: 'Cancel', event: function()
		{
			$('#custom-modal-window div.buttons').addClass('loader');
			$('#deploy-action-buttons input[name="deploy_action"]').val('delete-backup');
			$('#deploy-action-buttons input[name="deploy_token"]').val(hash).parent().submit();
		}});
	});
});