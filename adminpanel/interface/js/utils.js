$(document).ready(function()
{
	//Interface color theme
	$('#user-settings #change-theme').on('click', function()
	{
		$.ajax({
			type: 'POST',
			dataType: 'json',
			data: 'change-theme=' + $(this).attr('data-theme'),
			url: MVobject.adminPanelPath + '?ajax=session',
			success: function(data)
			{
				if(data.css_class)
					$('#container').attr('class', data.css_class);
				else
					$('#container').removeAttr('class');

				$('#user-settings #change-theme').attr('title', data.button_title).attr('data-theme', data.button_data);
			}
		});
	});

	if(typeof MVobject.getBrowserColorTheme != 'undefined')
	{		
		let theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';

		if(theme === 'dark')
			$('#container').addClass('dark-theme');

		$('#user-settings #change-theme').attr('data-theme', theme).click();
	}	

	//Sends the ajax request to continue the session
	function keepSessionAlive()
	{
		$.ajax({
			type: 'POST',
			data: 'continue=1',
			url: MVobject.adminPanelPath + '?ajax=session'
		});
	}
	
	//And then we run the script every few minutes
	setInterval(keepSessionAlive, 1000 * 60 * 3);

	//Changes the main url hash value in UA 
	function changeLocationHashValue(hash = '')
	{
		let url = new URL(window.location);

		if(url.hash === hash)
			return;

		url.hash = hash;
		window.history.replaceState({}, document.title, url);
	}

	if(MVobject.currentView === 'index' || location.href.match(/&cleanup/))
		changeLocationHashValue('');

	//Air datepicker calendar run
	function runAirDatepicker(item)
	{
		if($(item).prop('disabled') || $(item).prop('readonly') || $(item).parent().hasClass('not-editable-field'))
			return;

		$(item).attr('autocomplete', 'off');

		let dateAndTime = item.classList.contains('form-date-time-field');
		let inModal = $(item).parent().hasClass('multi-value-select');
		let selected = false;

		if($(item).val())
			if(selected = MVobject.convertDateIntoInternational($.trim($(item).val())))
				selected = [selected];

		let airDatepickerCalendar = new AirDatepicker(item, {
			selectedDates: selected,
			autoClose: !dateAndTime,
			timepicker: dateAndTime,
			position: 'bottom right',
			inline: false,
			onSelect: function(date)
			{
				//Bulk action value processing
				if(inModal)
					dialogs.setSelectedMultiActionDateTime(date.formattedDate);
			}
		});

		if(typeof airDatepickerLocale !== 'undefined')
		{
			if(MVobject.dateFormat)
				airDatepickerLocale.dateFormat = MVobject.dateFormat.replace('mm', 'MM');

			airDatepickerCalendar.update({locale: airDatepickerLocale});
		}
	}

	//Pass function into other module
	dialogs.runAirDatepicker = runAirDatepicker;
	
	$('input.form-date-field, input.form-date-time-field').each(function()
	{
		runAirDatepicker(this);
	});
	
	$("td.not-editable-field").find(":checkbox, :text, :password, :file, textarea, select").attr("disabled", "disabled");
	$("td.not-editable-field").find("div.upload-buttons").empty();
	$("td.not-editable-field:has(div.upload-buttons)").find("div.controls").remove();	
	
	//Moves the items in many to many lists
	$("div.m2m-buttons span.m2m-left, div.m2m-buttons span.m2m-right").click(function()
	{
		let from = ".m2m-not-selected";
		let to = ".m2m-selected";
		
		if(this.className == "m2m-left")
		{
			from = ".m2m-selected";
			to = ".m2m-not-selected";			
		}
		
		$(this).parents("div.m2m-wrapper")
			   .find("select" + from + " option:selected")
			   .each(function()
				{				   
				   $(this).removeAttr("selected")
			    	       .parents("div.m2m-wrapper")
			    	       .find("select" + to)
			    	       .append($(this));
				});
		
		$(this).parents("div.m2m-wrapper").find("input[type='hidden']").val("");
		
		$(this).parents("div.m2m-wrapper").find("select.m2m-selected option, div.search-buffer option").each(function()
		{
			let value = $(this).parents("div.m2m-wrapper").find("input[type='hidden']").val();
			
			value = value ? (value + "," + this.value) : this.value;
			$(this).parents("div.m2m-wrapper").find("input[type='hidden']").val(value);
		});
	});
	
	//Changes the order of table columns by moving the options in select
	$("div.m2m-buttons span.m2m-up, div.m2m-buttons span.m2m-down").click(function()
	{
		let values = [];
		let option = $(this).parent().prev().find("option:selected:first");
		
		if(this.className == "m2m-up")
			option.insertBefore(option.prev());
		else
			option.insertAfter(option.next());
			
		if($(this).parents("div.m2m-wrapper").hasClass("group-datatype") || 
		   $(this).parents("div.m2m-wrapper").hasClass("csv-fields"))
		{
			$(this).parents("div.m2m-wrapper").find("select.m2m-selected option, div.search-buffer option").each(function()
			{
				values.push(this.value);
			});

			$(this).parents("div.m2m-wrapper").find("input[type='hidden']").val(values.join(","));
		}			
	});
	
	//Deletes the file and shows back the file input
	$("div.file-input").each(function()
	{
		$(this).find("span[class='delete']").click(function()
		{
			if($(this).parents("td.field-content").hasClass("not-editable-field"))
				return;
			
			var _this_ = this;

			$(this).parent().fadeOut(300, function()
			{	
				$(_this_).parent().next().removeClass("no-display");
				$(_this_).parent().remove();
			}); 
		});
	});
	
	//Deletes the image and shows back the file input
	$("div.image-input").each(function()
	{		
		$(this).find("span").click(function()
		{
			if($(this).parents("td.field-content").hasClass("not-editable-field"))
				return;
			
			var _this_ = this;

			$(this).parents("div.image-input").fadeOut(300, function()
			{	
				$(_this_).parents("div.image-input").next().removeClass("no-display");
				$(_this_).parents("div.image-input").remove();
			}); 
		});
	});
	
	//Common function for adding uploaded image into multi images area
	function addUploadedMultiImage(element_area_id, data)
	{
		let image = "<div class=\"images-wrapper\"><div class=\"controls\" data=\"" + data.image + "\">"; 
		image += "<span class=\"first\" title=\"" + MVobject.locale("move_first") + "\"></span> ";
		image += "<span class=\"left\" title=\"" + MVobject.locale("move_left") + "\"></span>";
		image += "<span class=\"right\" title=\"" + MVobject.locale("move_right") + "\"></span> ";
		image += "<span class=\"last\" title=\"" + MVobject.locale("move_last") + "\"></span>";
		image += "<span class=\"comment\" title=\"" + MVobject.locale("add_edit_comment") + "\"></span>";
		image += "<span class=\"delete\" title=\"" + MVobject.locale("delete") + "\"></span></div>";
		
		let big_image = data.small_image.replace("admin/", "");
		
		image += "<a href=\"" + big_image + "\" target=\"_blank\"><img src=\"" + data.small_image + "\" /></a></div>";

		$(element_area_id).find("p.no-images").remove();
		$(element_area_id + " div.uploaded-images").append(image);		
		$(element_area_id + " div.uploaded-images").find("div.images-wrapper:last").hide().fadeIn(400);
	}

	//Uploads one image to the server and adds it into the list

	$('form div.images-area input.multi-images-upload').on('change', async function()
	{
		let max_files = parseInt($(this).parent().attr('data-max-quantity'));
		let max_size = parseInt($(this).parent().attr('data-max-size'));
		let files = $(this)[0].files;
		let total_size = 0;

		for(var file of files)
			total_size += file.size;		

		if(files.length === 0)
			return;
		else if(files.length > max_files || total_size > max_size)
		{
			$.modalWindow.open($(this).parent().text(), {css_class: 'alert'});
			$(this).val('');

			return;
		}
		
		let _this = $(this);
		let element_area_id = '#' + $(this).parents('div.images-area').attr('id');
		let loader = $(this).parents('div.upload-buttons');
		let form_data = new FormData();
		let name = $(this).attr('data');
		let field_name = name.replace('[]', '');
		let url = MVobject.adminPanelPath + '?ajax=upload-images' + '&model-name=' + $('form.model-elements-form').attr('data-model');
		url += '&field-name=' + field_name;

		loader.addClass('loading');

		for(let i = 0; i < files.length; i ++)
			form_data.append(name, files[i]);

		form_data.append(field_name, $(element_area_id + " input[name='" + field_name + "']").val());

		$.ajax({
			url: url,
			type: 'POST',
			data: form_data,
			dataType: 'json',
			processData: false,
			contentType: false,
			success: function(data)
			{
				$(element_area_id + ' div.images-error').remove();
				_this.val('');
				
				if(!data)
				{
					loader.removeClass('loading');
					return;
				}

				if(data.error)
				{
					let errors_message = "<p>" + data.error + "</p>";
        			
       				if(data.wrong_files)
				    {
       					errors_message += "<p>" + MVobject.locale("not_uploaded_files");
       					errors_message += ": " + data.wrong_files + ".</p>";
				    }
       				
       				$(element_area_id).prepend("<div class=\"images-error\">" + errors_message + "</div>");
       				$(element_area_id + " div.images-error").hide().fadeIn(400);
				}
				
				if(data.uploaded_images)
				{
					let images = data.uploaded_images;
					
					for(let i = 0; i < images.length; i ++)
						addUploadedMultiImage(element_area_id, {image: images[i]['original'], small_image: images[i]['small']});

					$(element_area_id + " input[name='" + field_name + "']").val(data.input_value);
				}				

				loader.removeClass('loading');
			}
		});
	});
		
	//Deletes one image from list of multi_images
	$("div.images-wrapper span.delete").live("click", function()
	{
		$(this).parents("div.images-wrapper").fadeOut(300, function()
		{
			let number = $(this).siblings().length;
			let area = $(this).parents("div.images-area");

			$(this).remove();

			if(!number)
			{
				area.find("input[type='hidden']").val('');
				area.prepend("<p class=\"no-images\">" + MVobject.locale("no_images") + "</p>");

				return;
			}

			refreshImagesOrder(area.find('div.images-wrapper:first'));
		});
	});
	
	//Opens dialog modal to add a comment for multi image
	$("div.images-wrapper span.comment").live("click", function()
	{
		dialogs.showConfirmMessage('{add_image_comment}', '', '');
		
		let id = $(this).parent().attr("data");
		let comment = $(this).parent().next().find("img").attr("title");
		comment = comment ? $.trim(comment) : '';
		
		let html = "<textarea id=\"image-comment-text\" name=\"" + id + "\">" + comment + "</textarea>";
		$("#message-confirm-delete div.message").append(html);		
		$("#message-confirm-delete #butt-ok").attr("name", "comment->" + id);
	});
	
	//Changes the multi_images input value according to the positions of images in list 
	function refreshImagesOrder(object)
	{
		let result = [];

		$(object).parents("div.uploaded-images").find("div.images-wrapper").each(function(index, element)
		{
			let one = {
				image: $(element).find("div.controls").attr("data"),
				comment: $(element).find("div.controls").next().find("img").attr("title") 
			};

			result.push(one);
		});

		let bytes = new TextEncoder().encode(JSON.stringify(result));
  		let binary = Array.from(bytes, (byte) => String.fromCodePoint(byte)).join('');
				
		$(object).parents("div.images-area").find("input[type='hidden']").val(btoa(binary));
	}
	
	//Moves image to the first position in list
	$("div.images-wrapper span.first").live("click", function()
	{
		let element = $(this).parents("div.images-wrapper");
		let index = element.index();
		
		if(parseInt(index) == 0)
			return;
		
		let first_element = $(this).parents("div.uploaded-images").find("div.images-wrapper:first");
		
		element.insertBefore(first_element);
		refreshImagesOrder(this);
	});
	
	//Moves image to the one position upper
	$("div.images-wrapper span.left").live("click", function()
	{
		let element = $(this).parents("div.images-wrapper");
		let index = element.index();
		let prev_element = $(this).parents("div.uploaded-images").find("div.images-wrapper:eq(" + (index - 1) +")");
		
		if(parseInt(index))
			element.insertBefore(prev_element);
		
		refreshImagesOrder(this);
	});
	
	//Moves image to the one position lower
	$("div.images-wrapper span.right").live("click", function()
	{
		let element = $(this).parents("div.images-wrapper");
		let size = $(this).parents("div.uploaded-images").find("div.images-wrapper").size() - 1;
		let index = element.index();
		let next_element = $(this).parents("div.uploaded-images").find("div.images-wrapper:eq(" + (index + 1) +")");
		
		if(index < size)
			element.insertAfter(next_element);
		
		refreshImagesOrder(this);
	});
	
	//Moves image to the last position in list
	$("div.images-wrapper span.last").live("click", function()
	{	
		let element = $(this).parents("div.images-wrapper");
		let size = $(this).parents("div.uploaded-images").find("div.images-wrapper").size() - 1;
		let index = element.index();
		
		if(index >= size)
			return;
		
		let last_element = $(this).parents("div.uploaded-images").find("div.images-wrapper:last");
		
		element.insertAfter(last_element);		
		refreshImagesOrder(this);
	});
	
	//If multi images field is not editable we hide control buttons
	$("div.images-area").each(function()
	{
		if($(this).find("input[disabled='disabled']").size())
			$(this).find("div.controls, input[type='file']").remove().end().find("div.upload-here").text("");
	});
	
	//Operates the filter's parameters if we have parent field
	var paramsKeeper = {normal: '', filter: ''};
	
	$("#admin-filters :checkbox").click(function()
	{
		var params = $("#admin-filters input[name='initial-form-params']").val();
		
		if(!paramsKeeper.normal)
			paramsKeeper.normal = params;
		
		if(!paramsKeeper.filter)
		{
			var parent_field = this.name.replace(/^parent-/, '');
			var re = new RegExp(parent_field + '=-?[0-9]+');
			paramsKeeper.filter = params.replace(re, '');
		}
		
		params = $(this).is(":checked") ? paramsKeeper.filter : paramsKeeper.normal;
		$("#admin-filters input[name='initial-form-params']").val(params);
	});
	
	//Filters form processing
	$("#filters-submit").click(function()
	{		
		let values = $("#admin-filters").find(":input, select, :checkbox:checked").serializeArray();
		let filled_values = [];
		
		$.each(values, function(key, val) //Collects only filled fields of form
		{
			if($.trim(val.value))
			{
				if(val.name != "initial-form-params")
					val.value = encodeURIComponent($.trim(val.value));

				filled_values.push(val.name + "=" + val.value);
			}
		});
		
		filled_values = filled_values.join("&").replace("initial-form-params=", "");
		filled_values = filled_values.replace("+", "%2B");

		let path = document.location.href.replace(/\?.*$/, "");
		document.location = path + "?" + filled_values + '&action=index';
		
		return false;
	});
	
	//Reset the filters form and reload the page
	$("#filters-reset").click(function()
	{
		$("#admin-filters input:text").val("");
		$("#admin-filters select option").removeAttr("selected");
		
		let params = $("input[name='initial-form-params']").val();
		let path = document.location.href.replace(/\?.*$/, "");

		document.location = path + "?" + params + '&action=index';
	});
	
	//Submits the search form when press 'enter' in the text field
	$("#admin-filters input:text").live("keyup", function(e)
	{
		if(e.keyCode == 13 && !$(this).hasClass("autocomplete-input"))
			$("#filters-submit").trigger("click");
	});
	
	//Disabled long list select of mode in filters column
	$("#admin-filters div.long-list-select select").each(function()
	{
		if($(this).val())
			$(this).parent().next().val("").attr("disabled", "disabled");
	});
	
	//Changes the mode of long list filter in admin panel
	$("#admin-filters div.long-list-select select").live("change", function()
	{
		var value = $.trim($(this).val());
		
		if(!value || value == "-" || value == "*")
			$(this).parent().next().val("").next().val(value);
		
		if(value)
			$(this).parent().next().attr("disabled", "disabled");
		else
			$(this).parent().next().removeAttr("disabled");
	});
	
	//Add new filter in list
	$("#add-filter").change(function()
	{
		var name = $(this).val();
		var select = this;
		
		if(name)
		{
			var model = $(this).parent().attr("id");
				
			$.ajax({
				type: "POST",
				dataType: "html",
				url: MVobject.adminPanelPath + "?ajax=filters",
				data: "model=" + model.replace(/^model-/, "") + "&add-filter=" + name,
				success: function(data)
				{
					if(!data)
					{
						location.reload();
						return;
					}
					
					$(data).insertBefore("#admin-filters div.manage-filters");
					$(select).find("option[value='" + name + "']").appendTo("#remove-filter");
					$("#remove-filter option").removeAttr("selected");
					$("#remove-filter option[value='']").attr("selected", "selected");

					$('#model-filters input.form-date-field, #model-filters input.form-date-time-field').each(function()
					{
						runAirDatepicker(this);
					});

					$('#admin-filters input.autocomplete-input').each(function()
		  		  	{
						runAutocomplete(this);
		  		  	});
				}
			});
		}		
	});
	
	//Remove one filter from list
	$("#remove-filter").change(function()
	{
		var name = $(this).val();
		
		if(name)
		{
			$("#filter-" + name).next().fadeOut(300, function(){ $(this).remove(); });
			$("#filter-" + name).fadeOut(300, function(){ $(this).remove(); });
			
			$(this).find("option[value='" + name + "']").appendTo("#add-filter");
			$("#add-filter option").removeAttr("selected");
			$("#add-filter option[value='']").attr("selected", "selected");
		}
	});
	
	//Change the visibility of model filters in session
	function changeFilterVisibility(value)
	{
		let params = "model=" + MVobject.currentModel + "&show-filters=" + (value ? "1" : "0");
				
		$.ajax({
			type: "POST",
			dataType: "text",
			url: MVobject.adminPanelPath + "?ajax=filters",
			data: params
		});		
	}
	
	//Hides filters list in admin panel 
	$(document).on("click", "#hide-filters", function()
	{
		$("#model-filters").addClass("no-display");
		$("#show-filters").removeClass("no-display");
		$("#model-table-wrapper").addClass("hidden-filters");
		
		changeFilterVisibility(false);
	});
	
	//Shows the filters column
	$(document).on("click", "#show-filters", function()
	{
		$("#model-table-wrapper").removeClass("hidden-filters");
		$("#model-filters").removeClass("no-display");
		$("#show-filters").addClass("no-display");
		
		changeFilterVisibility(true);
	});
	
	//Changes the limit of records per page
	$("div.pager-limit select").live("change", function()
	{
		let name = $(this).parent().find("input").attr("name");
		let params = $(this).parent().find("input").val();
		let href = MVobject.adminPanelPath;
		
		if(params == 'filemanager')
			href += "?view=filemanager&pager-limit=" + this.value;
		else if(MVobject.currentView == "search")
			href += "?view=search&" + name + "=" + params + "&pager-limit=" + this.value;
		else
			href += "?" + params + "&action=index&pager-limit=" + this.value;
		
		location.href = href;
	});
	
	//Shows or hides multi actions menu
	$("div.multi-actions-menu input.button-list").click(function()
	{
		$(".multi-actions-menu ul").hide();

		if($("table.model-table tr:gt(0) :checkbox:checked").size())
			$(this).parent().find("ul").css("width", $(this).outerWidth() - 2).toggle();
		else
			$(this).parent().find("ul").hide();
		
		//Moves bottom multi actions menu
		if($(this).parent().prop("id") == "bottom-actions-menu")
		{
			let menu = $("#bottom-actions-menu ul");
			menu.css("top", (menu.outerHeight() * -1) + "px");
		}
		
		return false; //Stops event to go upper
	});
			
	//Adds scroll bar if it's many multi actions in menu
	if($("div.multi-actions-menu").size() && $("div.multi-actions-menu:first ul").height() >= 280)
		$("div.multi-actions-menu ul").addClass("vertical-scroll");
	
	//Starts multi action dialog
	$("div.multi-actions-menu ul li").click(function()
	{
		let css_class = $(this).attr("class");
		
		if(css_class == "has-no-rights" || css_class == "has-no-rights-0" || css_class == "has-no-rights-1")
		{
			$.modalWindow.open(MVobject.locale("no_rights"), {css_class: "alert"});
			return;
		}
		
		let multi_action = css_class.replace("multi-", "");
		let multi_value = "";
		
		if(multi_action.match(/-(0|1)$/))
		{
			multi_value = multi_action.replace(/.*-(0|1)$/, '$1');
			multi_action = multi_action.replace(/-(0|1)$/, '');
		}
		else if(multi_action.match(/-(add|remove)$/))
		{
			multi_value = multi_action.replace(/.*-(add|remove)$/, '$1');
			multi_action = multi_action.replace(/-(add|remove)$/, '');
		}
		else if(multi_action != 'delete' && multi_action != 'restore')
			multi_value = 0;
		else
			multi_value = 1;
		
		dialogs.showMultiActionMessage(multi_action, multi_value);
	});
	
	//Quick edit of model table number and string fields
	if($("#model-table-form table tr").size() > 1 && $("#model-table-form table tr.no-hover").size() == 0 && 
	   $("#model-table-form table td[id^='quick-edit-']").size())
		$("input.mass-quick-edit").click(function()
		{
			$.ajax({
				type: "POST",
				data: "check=1",
				url: MVobject.adminPanelPath + "?ajax=session",
				success: function(data)
				{	
					if(!data)
						location.reload();
				}
			});
			
			let pager_limit = parseInt($(this).attr("id").replace("quick-limit-", ""));
			
			if(pager_limit > 0)
			{
				$.modalWindow.open(MVobject.locale("quick_edit_limit", {number: pager_limit}), {css_class: "alert"});
				return;
			}
			
			$("div.form-no-errors, div.form-errors").remove();
			
			//Wraps table values into inputs in order to edit them
			$("#model-table-form td.edit-string, #model-table-form td.edit-number").each(function()
			{
				let value = $.trim($(this).html());
				
				if($(this).hasClass("edit-number"))
					value = value.replace(",", ".").replace(/\s/gi, "");
				else
				{
					value = (value == "-") ? "" : value;
					
					if(value.indexOf("<a ") == 0 && value.indexOf("</a>") != -1)
						value = value.replace(/<\/?[^>]+>/gi, "");
					
					value = value.replace(/"/gi, "&quot;");
				}
							
				$(this).html('<input type="text" name="' + this.id + '" value="' + value + '" />');			
			});
			
			$(this).remove();
			$("input.cancel-quick-edit, input.save-quick-edit").show();			
			
			//Extra buttons if we have long list of records on our page
			if($("table.model-table tr").size() > 11)
			{
				let extra_buttons = $("input.cancel-quick-edit, input.save-quick-edit").clone();
				extra_buttons.appendTo($("#bottom-actions-menu"));
			}
			
			$("input.cancel-quick-edit").click(function() { location.reload(); });
			
			$("input.save-quick-edit").click(function() //Save all values
			{
				let params = "model=" + MVobject.currentModel + "&" + $("#model-table-form").serialize();
				
				$.ajax({
					type: "POST",
					dataType: "json",
					url: MVobject.adminPanelPath + "?ajax=quick-edit",
					data: params,
					success: function(data)
					{
						if(!data || (data.updated && !data.general_errors && !data.wrong_fields))
							location.reload();
						
						if(data.general_errors) //Top error message
						{
							$("div.form-errors").remove();
							let message = '<div class="form-errors">' + data.general_errors + '</div>';
							$(message).insertAfter("#model-table h3.column-header").hide().fadeIn(500);
						}
						
						$("#model-table-form td").removeClass("quick-error-value");
						
						if(data.wrong_fields) //Marks inputs with wrong values
							$(data.wrong_fields).addClass("quick-error-value");
					}
				});
		   });
	});
		
	//Empty recycle bin button
	$("#empty-recycle-bin").on("click", function()
	{
		if($(this).hasClass("has-no-rights"))
		{
			$.modalWindow.open(MVobject.locale("no_rights"), {css_class: "alert"});
			return;
		}
		
		$.ajax({
			type: "POST",
			dataType: "text",
			url: MVobject.adminPanelPath + "?ajax=multi-actions",
			data: "empty-recycle-bin=count",
			success: function(data)
			{	
				if(!$.trim(data))
				{
					if($("table.model-table :checkbox").size() > 1)
						location.reload();
					
					return;
				}
				
				var message = MVobject.locale("delete_many", {number_records: data});
				recycleBinRecordsCount = parseInt(data);
				$("#message-confirm-delete div.message").removeClass("update").addClass("delete").html(message);
				$("#message-confirm-delete").overlay(MVobject.paramsForDialogs).load();
				$("#message-confirm-delete #butt-ok").attr("name", "method->emptyRecycleBin");
			}
		});
	});
	
	//Highlights the row
	$("table.model-table tr:gt(0), #rights-table tr").live("mouseover", function()
	{
		$(this).removeClass("moved-line");
		
		if(!$(this).hasClass("no-hover"))
			$(this).addClass("active-line"); 	
	});
	
	//Moves out the hightlight form table row if it's not cahecked by checkbox
	$("table.model-table tr:gt(0)").live("mouseout", function()
	{
		if(!$(this).find("td:has(:checkbox:checked)").size())
			$(this).removeClass("active-line"); 
	}); 
	
	//Moves out the hightlight form rights table rows
	 $("#rights-table tr").live("mouseout", function()
	 {
		 $(this).removeClass("active-line"); 
	 });
	
	//Highlights the checked row
	$("table.model-table tr:gt(0) :checkbox").click(function()
	{
		if($(this).is(":checked"))
			$(this).parents("tr").addClass("active-line");
		else
			$(this).parents("tr").removeClass("active-line");
	});
	
	//Makes top checkbox able to mark all checkboxes in the list
	$("th.check-all :checkbox").click(function()
	{
		if(!$("table.model-table :checkbox").size())
			$(this).removeAttr("checked");  //If its no any checkbox in table we don't mark this checkbox
	
	    if($(this).is(":checked")) //Toggle the checking of all checkboxes
			$("table.model-table :checkbox:gt(0)").attr("checked", true).parents("tr").addClass("active-line");
		else
			$("table.model-table :checkbox:gt(0)").removeAttr("checked").parents("tr").removeClass("active-line");
	});
	
	//Keeps state if bool change ajax is in progress
	var boolChangeInProgress = false;
	
	//Make bool field icon clickable in model table to change it's value
	$("span.bool-field").on("click", function()
	{
		if($(this).hasClass('off'))
			return;
		
		if(!boolChangeInProgress)
			boolChangeInProgress = true;
		else
			return;
			
		var this_ = this;
		
		$.ajax({
			type: "POST",
			dataType: "json",
			url: MVobject.adminPanelPath + "?ajax=bool-change",
			data: "id=" + this.id + "&adminpanel_csrf_token=" + $("input[name='adminpanel_csrf_token']").val(),
			success: function(data)
			{
				if(data && data.title && data.css_class)
					$(this_).attr("title", data.title).removeClass("bool-true bool-false").addClass(data.css_class);
					
				boolChangeInProgress = false;
			}
		});		
	});
	
	//Showing the list of operations in model's table screen
	$("#operations-list-button").click(function()
	{
		$("#operations-menu").css("width", $(this).outerWidth() - 2).toggle();
		return false;
	});
	
	//Hides menu by click on any other element but button
  	$("#container").click(function()
	{
  		$("div.multi-actions-menu ul, #operations-menu, #fields-list div.list").hide();
  		
		if($("#models-list").hasClass('open'))
			$('#models-buttons span').click();
	});
  	
  	//Refers to model
  	$("#models-list a").click(function()
  	{
  		location.href = $(this).attr("href");
  		return false;
  	});
  	
  	//Stops event if click in models list
  	$("#models-list, #fields-list div.list").click(function(event)
	{
		event.stopPropagation();
	});

  	//Shows or hides the list of fields to show
	$("#fields-list-button").click(function(event)
	{
		event.stopPropagation();
		$(this).next().toggle();
	});
	
	//Applies the action to show the selected fields in table
	$("#fields-list input.apply").click(function()
	{
		if(!$(this).parents("div.list").find("select.m2m-selected option").size())
			return;
		
		var params = [];
		
		$(this).parents("div.list").find("select.m2m-selected option").each(function()
		{
			params.push($(this).val());
		});
		
		$.ajax({ //Writes params into session on the server
			type: "POST",
			url: MVobject.adminPanelPath + "?ajax=display-fields",
			data: MVobject.urlParams + "&model_display_fields=" + params.join(","),
			success: function(data)
			{
				let path = MVobject.adminPanelPath + '?'+ MVobject.urlParams;
				path += '&action=' + MVobject.currentView;
				
				location.href = path;
			}
		});
	});
	
	//Close of selected fields window
	$("#fields-list input.cancel").click(function()
	{
		$("#fields-list-button").click();
	});
	
  	//Submit model admin form
  	$("#submit-button").click(function()
  	{
		if(!$("form.model-elements-form").hasClass("sku-process-block"))
			$("td.bottom-navigation input[type='button'], #top-save-button").off("click");
		
  		$("form.model-elements-form").submit();
  	});
	  	
  	//Changes the actions of form if we dont want to go back to index page of module
  	$("#continue-button, #create-edit-button").click(function()
  	{
  		let action = (this.id == "continue-button") ? "&continue" : "&edit";
  		let form_action = $("form.model-elements-form").attr("action");
  		
		if(!$("form.model-elements-form").hasClass("sku-process-block"))
			$("td.bottom-navigation input[type='button'], #top-save-button").off("click");
		
		if(form_action.match(/#\w+/))
			form_action = form_action.replace('#', action + '#');
		else
			form_action += action;

  		$("form.model-elements-form").attr("action", form_action).submit();
  	});
	
  	//Extra save button on top
  	$("#top-save-button").click(function()
  	{
  		$("td.bottom-navigation input[type='button']:first").click();
  	});
  	
	//Shows / hides list of models
	$("#models-buttons span").click(function()
	{
		if($("#models-list").hasClass("open"))
		{
			$("#models-list").animate({top: '-200%', opacity: 0}, 500);

			setTimeout(() => {
				$("#models-list").removeClass("open").css({top: '', opacity: '', display: '', transition: ''});
			}, 800);
		}
		else
		{
			$("#models-list").addClass('open')
							 .css({display: 'block', top: '85px', opacity: 0.8})
							 .animate({top: '70px', opacity: 1}, 400, function()
							 {
								$("#models-list").css('transition', 'top 0.5s ease');
							 });
		}

		return false;
	});
	 	  	
  	//Allies the moving action for rows on table of model (order type fields)
  	$("table.model-table td div[class^='move_position_'] span[class!='number']").click(function()
  	{
  		let field = $(this).parents('div').attr('class').replace(' ordering-area', '');
  		model_field = field.replace(/^move_position_/, '');
  		
  		if(model_field != MVobject.sortField)
  		{
			$.modalWindow.open(MVobject.locale("sort_by_column"), {css_class: "alert"});
  			return;
  		}
  		else if(MVobject.allParentsFilter)
  		{
  			let data_ = {field: MVobject.allParentsFilter};
			$.modalWindow.open(MVobject.locale("all_parents_filter", data_), {css_class: "alert"});
  			return;
  		}
  		else if(MVobject.relatedParentFilter)
  		{
  			let data_ = {field: MVobject.relatedParentFilter};
			$.modalWindow.open(MVobject.locale("parent_filter_needed", data_), {css_class: "alert"});

  			return;
  		}
  		else if(typeof(MVobject.dependedOrderFields[model_field]) != "undefined")
  		{
  			let data_ = {field: MVobject.dependedOrderFields[model_field]};
			$.modalWindow.open(MVobject.locale("parent_filter_needed", data_), {css_class: "alert"});

  			return;
  		}
  		
		let row = $(this).parents("tr");

		switch(this.className)
  		{
			case "top":	$(row).insertAfter("table.model-table tr:first");
  				break;	
  			case "up": $(row).insertBefore($(row).prev());
  				break;
  			case "down": $(row).insertAfter($(row).next());
  				break;
  			case "bottom": $(row).insertAfter("table.model-table tr:last");
  				break;
  		}
		
		let start_order = MVobject.startOrder;
		let data_for_ajax = [];
		
		$("table.model-table tr:gt(0)").each(function()
		{
			let number = $(this).find("div." + field + " span.number");
			let id = number.attr('id');
			number.text(start_order);
			
			data_for_ajax.push(id.replace(/.*_(\d+)$/, "$1") + "-" + start_order ++);
		});
		
		data_for_ajax = "orders_update_data=" + data_for_ajax.join("_") + "&" + MVobject.urlParams;
		data_for_ajax += "&model_field=" + model_field;
		data_for_ajax += "&adminpanel_csrf_token=" + $("input[name='adminpanel_csrf_token']").val();
		
		$.ajax({
			type: "POST",
			url: MVobject.adminPanelPath + "?ajax=orders",
			data: data_for_ajax
		});
		
  		$("table.model-table td div span").removeClass("hidden").parents("table.model-table")
  										  .find("tr").removeClass("active-line");
  		
  	    $("table.model-table tr").removeClass("moved-line");
  	    $("table.model-table tr:eq(" + row.index() + ")").addClass("moved-line");	  
  	});

	//Adds current open tab parameter to url
	function addUrlHashToVersionsLinks(hash = '')
	{
		if(hash === '')
		{
			let _hash = new URL(window.location).hash;
			
			if(_hash.match(/#active-tab-\d+/))
				hash = _hash;
		}
		
		$('#versions-table a').each(function()
		{
			let href = $(this).attr('href').replace(/#active-tab-\d+/, '') + hash;
			$(this).attr('href', href);
		});
	}
  	
  	//Reload the list of versions after the paginator action
  	function updateVersionsList(params)
  	{
  		let version = '';
  		
  		if(location.href.match(/\?.*version=\d+/))
  		{
  			version = location.href.replace(/.*\?.*version=(\d+).*/, '$1');
  			version = "&version=" + parseInt(version); 
  		}
  		  		
		$.ajax({
			type: "POST",
			url: MVobject.adminPanelPath + "?ajax=versions",
			dataType: "html",
			data: MVobject.urlParams + params + version,
			success: function(data)
			{
				if(!data)
				{
					location.reload();
					return;
				}
				
				$("#versions-table, #versions-pager, #versions-limit").remove();
				$("#model-versions div.column-inner").append(data);
				$("#versions-table, #versions-pager, #versions-limit").hide().fadeIn(500);

				addUrlHashToVersionsLinks();
			}
		});
  	}
  	
  	//Vesions pager actions
  	$("#versions-pager div.pager a").live("click", function()
  	{
		let versions_page = $(this).attr("href");
  		versions_page = "&versions-page=" + parseInt(versions_page.replace(/.*versions-page=(\d+).*/, "$1"));
  		updateVersionsList(versions_page);
  		
  		return false;
  	});
  	
  	//Sets new limit for versions pager
  	$("#versions-pager div.limit select").live("change", function() 
  	{
  		let pager_limit = "&versions-pager-limit=" + parseInt($(this).val());
  		updateVersionsList(pager_limit);
  	});
  	  	
  	//Autocomplete field for long lists text inputs
  	if(!$("#model-form-tabs").size())
	{
	  	$("input.autocomplete-input").each(function(index, element)
	  	{
	  		runAutocomplete(element);
	  	});
	}
  	else
  	{
		let tab = new URL(window.location).hash.replace('#active-tab-', '');

		if(!tab || tab > $('#model-form-tabs ul li').length)
			tab = 1;
		else
		{
			let action = $('form.model-elements-form').attr('action').replace(/#active-tab-\d+/, '');
			$('form.model-elements-form').attr('action', action + '#active-tab-' + tab);
		}

		tab = 'tab-group-' + tab;

		$('#model-form-tabs ul li#' + tab).addClass('active');
		$('.model-elements-form > table tr.' + tab).removeClass('no-display');

  		$("form.model-elements-form tr").each(function()
  		{
  			if(!$(this).hasClass("no-display") && $(this).find("input.autocomplete-input").size())
  				runAutocomplete($(this).find("input.autocomplete-input"));
  		});

		addUrlHashToVersionsLinks();
  	}
  	
  	//Not selected m2m options ajax search
  	$("input.m2m-not-selected-search").keyup(function(event)
    {
  		if(event.keyCode == 16)
  			return;
  			
  		let request = encodeURIComponent($.trim($(this).val()));
  		let field = $(this).parents(".m2m-wrapper").find("input[type='hidden']").attr("name");
  		let ids = $(this).parents(".m2m-wrapper").find("input[type='hidden']").val();
  		let this_ = this;
  		let params = MVobject.urlParams + "&query=" + request + "&field=" + field + "&ids=" + ids;
		
  		if(!request)
  		{
  			$(this).parents("div.m2m-wrapper").find("select.m2m-not-selected").empty()
  			return;
  		}
		
  		if($(this).parents("div.m2m-wrapper").hasClass("group-datatype") && $(this).parents("div.m2m-wrapper").attr("id"))
  			params += "&self_id=" + $(this).parents("div.m2m-wrapper").attr("id").replace("group-self-id-", "");
  		
		$.ajax({
			type: "POST",
			url: MVobject.adminPanelPath + "?ajax=m2m-search",
			dataType: "html",
			data: params,
			success: function(data)
			{
				$(this_).parents("div.m2m-wrapper").find("select.m2m-not-selected").empty().append(data);
			}
		});
    });
  	
  	//Selected m2m and group option search
	$("input.m2m-selected-search").keyup(function()
    {
		let request = $.trim($(this).val());
		let select = $(this).parents("div.m2m-wrapper").find("select.m2m-selected");
		let buffer = $(this).parents("div.m2m-wrapper").find("div.search-buffer");
  		
  		if(!request)
  		{  			
  			$(buffer).find("option").appendTo(select);
  			return;
  		}
  		
  		let re = request.replace(/([.*+?^=!:${}()|\[\]\/\\])/g, "\\$1");
  		re = new RegExp(re, "i");
  		select.find("option").appendTo(buffer);
  		
  		$(buffer).find("option").each(function()
  		{
  			if($(this).text().match(re))
  				$(this).appendTo(select);
  		});
    });
	
	//Cancel button in create/update form
	$('#model-cancel').click(function()
  	{
  		location.href = $(this).attr('rel');
  	});
	
	//Tabs switching in create/update form
	$('#model-form-tabs ul li').click(function()
	{
		if($(this).hasClass('active'))
			return;
		
		$(this).addClass('active').siblings().removeClass('active');
		
		let group = parseInt($(this).attr('id').replace('tab-group-', ''));
		let tab = group > 1 ? '#active-tab-' + group : '';
		let action = $('form.model-elements-form').attr('action').replace(/#active-tab-\d+/, '') + tab;

		$('form.model-elements-form').attr('action', action);		
		$("form.model-elements-form tr[class^='tab-group-']").removeClass('no-display').hide();
		$("form.model-elements-form tr[class='" + $(this).attr("id") + "']").show();
				
		$('form.model-elements-form tr[class="' + $(this).attr('id') + '"]').each(function()
		{
			if($(this).find('input.autocomplete-input'))
				runAutocomplete($(this).find('input.autocomplete-input'));
		});

		changeLocationHashValue(tab);
		addUrlHashToVersionsLinks(tab);
	});
	
	//Main global search in admin panel
    let global_search_options = { 
		serviceUrl: MVobject.adminPanelPath + "?ajax=search", 
		deferRequestBy: 500,
		noCache: true,
		onSelect: function(data, value, elem)
		{
			$("#header-search form").submit();
		}
    };

    $("#header-search input.string").autocomplete(global_search_options);
    
    //Top alert message in admin panel
    $("#hide-system-warnings").on("click", function()
    {
		$.ajax({
			type: "POST",
			url: MVobject.adminPanelPath + "?ajax=autocomplete",
			dataType: "text",
			data: "switch-off=warnings",
			success: function(data)
			{
				if(!data)
					location.reload();
				else
					$("#admin-system-warnings").fadeOut(300, function() { $(this).remove(); } );
			}
		});
    });
    
    //Autocomplete of text field by translit of another field
	$("input[rel^='translit-from-']").each(function()
	{
		var _this = this;
		var field = $(this).attr("rel").replace(/^translit-from-/, "");
		
		$(this).next().click(function()
		{
			var value = $(_this).parents("form.model-elements-form").find("input[name='" + field + "']").val();
			
			$.ajax({
				type: "POST",
				url: MVobject.adminPanelPath + "?ajax=autocomplete",
				dataType: "text",
				data: "action=translit&string=" + encodeURIComponent(value),
				success: function(data)
				{
					$(_this).val(data);		
				}
			});
		});
	});
	
	$("#user-settings-skin-select").on("change", function()
	{		
		applySelectedSkin($(this));
	});
	
	if($("div.migrations-page").size())
	{
		$.modalWindow.cancel_text = "Cancel";
		
		$("input.run-all-migrations").on("click", function()
		{
			$("#current-migration-value").val("all");
			$.modalWindow.open("Run all current migrations?", {form: $("#run-migrations-form")});
		});
		
		$("input.run-one-migration").on("click", function()
		{
			var key = $(this).prop("id").replace("migration-", "");
			$("#current-migration-value").val(key);
			$.modalWindow.open("Run selected migration?", {form: $("#run-migrations-form")});
		});
	}
	
	$("#model-table td a.action-delete, #model-table td a.action-restore").on("click", function()
	{
		let name = $(this).attr("data-name");
		let params = $(this).attr("data-action").split("-");
		
		if(params[2] == "deny")
			$.modalWindow.open(MVobject.locale("no_rights"), {css_class: "alert"});
		else
		{
			let action_key = params[1] + "_one";
			let message = MVobject.locale(action_key, {name: name});
			
			let href = "id=" + params[2] + "&admin-model-action-token=" + params[3] + "&operation=" + params[1]; 
			href = MVobject.adminPanelPath + "?" + MVobject.urlParams + "&action=index&" + href;
			
			$.modalWindow.open(message, {css_class: params[1], url: href});
		}
	});

	$(document).on('click', '#overlay, #exposeMask', function()
	{
		$('#custom-modal-window span.close, .message-confirm .head .close').click();
	});
});

//Variables for empting the recycle bin
var recycleBinRecordsCount = 0;
var recycleBinDeleteIterations = 0;

//Processing of empty recycle bin in admin panel
function emptyRecycleBin()
{
	$("#message-confirm-delete input.close").trigger("click");
	$("div.form-no-errors").remove();
	$("body").append("<div id=\"transparent-overlay\"></div>");
	$("#empty-recycle-bin").off("click").parent().addClass("small-loader").append('<span id="recycle-bin-percents">0%</span>');
	
	recycleBinDeleteIterations = Math.ceil(recycleBinRecordsCount / 50);
	removeDeletedRecords();
}

//One step of final delete process from recycle bin
function removeDeletedRecords()
{
	$.ajax({
		type: "POST",
		dataType: "text",
		url: MVobject.adminPanelPath + "?ajax=multi-actions",
		data: "empty-recycle-bin=process&iterations-left=" + recycleBinDeleteIterations,
		success: function(data)
		{
			recycleBinDeleteIterations --;
			
			if(recycleBinDeleteIterations) //Next iteration starts
			{
				var percents = 100 - Math.round((50 * recycleBinDeleteIterations / recycleBinRecordsCount) * 100);
				$("#recycle-bin-percents").text(percents + "%");
				
				removeDeletedRecords();				
			}
			else //Garbage is empty so we reload the page
			{
				$("#recycle-bin-percents").text("100%");
				$("#empty-recycle-bin").parent().removeClass("small-loader");
				location.reload();
			}
		}
	});
}

//When we put cursor into filled aucomplete input
var keepAutocompleteData = {text: "", id: false, field: false};

//Runs autocomplete for ling lists
function runAutocomplete(element)
{
	var data = MVobject.urlParams.split("&");
	var input_params = {};
	
	$("input.autocomplete-input, input.autocomplete-multi").live("keyup", function()
	{
		if(!$.trim($(this).val())) //Deletes previous value
			$(this).next().val("").trigger("change");
	});
		
	for(var i = 0; i < data.length; i ++)
	{
		var param = data[i].split("=");
		input_params[param[0]] = param[1];
	}
	
	input_params.field = $(element).next().attr("name");
	
	if($(element).next().attr("id")) //If it's multi action modal window
		input_params.ids = $(element).next().attr("id");
	
    var options = { 
	serviceUrl: MVobject.adminPanelPath + "?service=autocomplete",
	deferRequestBy: 200,
	noCache: true,
	params: input_params,
	onSelect: function(data, value, elem)
			  {
				  $(elem).next().val(value).trigger("change");
				  
				  if($(elem).next().hasClass('autocomplete-multi-value'))
				  {
						var form_action = $("#model-table-form").attr("action");
						form_action = form_action.replace(/multi_value=[^&]*/, "multi_value=" + value);
						$("#model-table-form").attr("action", form_action);						
				  }
				  
				  $(elem).blur();
			  }
	};

	$(element).autocomplete(options);
	
	$("input.autocomplete-input, input.autocomplete-multi").live("focus", function()
	{
		var text = $.trim($(this).val());
		var id = $.trim($(this).next().val());
		
		if(text && id)
		{
			keepAutocompleteData.text = text;
			keepAutocompleteData.id = id;
			keepAutocompleteData.field = $(this).next().attr("name");
		}
	});
	
	$("input.autocomplete-input, input.autocomplete-multi").live("blur", function()
	{
		if(!$(this).next().val())
			$(this).val("");
			
		if(keepAutocompleteData.field == $(this).next().attr("name") && $(this).next().val() && $(this).val() &&
		   keepAutocompleteData.id == $(this).next().val() && keepAutocompleteData.text != $.trim($(this).val()))
		{
			$(this).val("").next().val("").trigger("change");
		}
	});
}

//Action of export model's data into csv file
function exportIntoCSV()
{
	if(!$.trim($("input[name='csv_fields']").val()))
	{
		$.modalWindow.open(MVobject.locale("select_fields"), {css_class: "alert"});
		return;
	}

	location.href = MVobject.adminPanelPath + "?service=compose-csv&" + $("#csv-settings").serialize();
}

//Action of import daa from csv file into model's table
function importFromCSV()
{
	if($("#csv-upload-loader").hasClass("small-loader"))
		return;
	
	if(!$.trim($("input[name='csv_fields']").val()))
	{
		$.modalWindow.open(MVobject.locale("select_fields"), {css_class: "alert"});
		return;
	}
	else if(!$("#csv_file").val())
	{
		$.modalWindow.open(MVobject.locale("select_csv_file"), {css_class: "alert"});
		return;
	}
	
	$("#csv-upload-loader").addClass("small-loader");
	
	$('form#csv-settings').ajaxSubmit(
	{
		dataType: 'json',
		error: function(request, status, error)
		{
			$("div.form-no-errors, div.form-errors").remove();
			$("#csv-upload-loader").removeClass("small-loader");
			
			var message = '<div class="form-errors"><p>' + MVobject.locale("error_data_transfer");
			message += request.responseText ? "<br />" + request.responseText : ""; 
			message += '</p></div>';

			$(message).insertAfter("h3.column-header").hide().fadeIn(300);			
		},
		success: function(data)
		{
			if(!data)
			{
				location.reload();
				return;
			}
			
			$("div.form-no-errors, div.form-errors").remove();
			
			var css_class = data.error ? "form-errors" : "form-no-errors";
			var message = '<div class="' + css_class + '"><p>' + data.message + '</p></div>';
			
			$(message).insertAfter("h3.column-header").hide().fadeIn(300);
			$("#csv-upload-loader").removeClass("small-loader");
		}
	});
}

//Immediate showing of skin when we change select value by adding of css file
function applySelectedSkin(select)
{
	var path = MVobject.adminPanelPath + "interface/skins/" + $(select).val() + "/skin.css";
	var css_file = '<link id="skin-css" rel="stylesheet" type="text/css" href="' + path +'" />';
	
	$("#skin-css").remove();
	
	if($(select).val() != "none")
		$("head").append(css_file);
}

//Opens dialog window with available skins options to apply
function openSkinChooseDialog(skins)
{
	let select = "<div class=\"multi-value-select\"><select id=\"choose-skin-select\">";
	
	for(var i = 0; i < skins.length; i ++)
		select += "<option value=\"" + skins[i] + "\">" + skins[i] + "</option>";
	
	select += "</select></div>";
	
	dialogs.showConfirmMessage("{choose_skin}", "", "");
	$("#exposeMask, #message-confirm-delete div.close, #message-confirm-delete input.close").remove();

	$(select).appendTo($("#message-confirm-delete div.message"));
	
	$("#choose-skin-select").on("change", function()
	{		
		applySelectedSkin($(this));
	}).change();
	
	$("#butt-ok").off("click").on("click", function()
	{
		$.ajax({
			type: "POST",
			dataType: "text",
			url: MVobject.adminPanelPath + "?ajax=display-fields",
			data: "set-user-skin=" + $("#choose-skin-select").val(),
			success: function(data)
			{
				if(data)
					location.reload();
			}
		});
	});
}