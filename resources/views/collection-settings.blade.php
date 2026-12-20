@extends('layouts.app',['class'=> 'off-canvas-sidebar', 'activePage'=>'column-config'])

@push('js')
 <link rel="stylesheet" href="/build/assets/css/jquery-ui.min.css">
  <script src="/build/assets/js/jquery-ui.min.js"></script>
  <script>
  $( function() {
	  $( "#accordion" ).accordion({
	  	'collapsible': true,
  		'active':false,
		'heightStyle': "content",
  	});
  } );
  </script>
<script>
$(document).ready(function() {
    $('input[name="use_custom_template"]').on('change', function() {
        if ($(this).val() === '1') {
            $('#template-editors').slideDown();
        } else {
            $('#template-editors').slideUp();
        }
    });
});
</script>
<link href="/build/assets/css/select2.min.css" rel="stylesheet" />
<script src="/build/assets/js/select2.full.min.js"></script>
<script>
$(document).ready(function() {
    $("#selectsequence").select2();
	$('#selectsequence').on("select2:select", function (evt) {
		var element = evt.params.data.element;
  		var $element = $(element);
  		$element.detach();
  		$(this).append($element);
  		$(this).trigger("change");
	});
});
  </script>
<script>
$(document).ready(function() {
	var $plansBody = $('#soap-plans-tbody');

	function suggestPlanCode(planName, customerType) {
		var nameMap = {
			'Life Membership': 'LIFE',
			'Annual Membership': 'ANNUAL',
			'Tri-Annual Membership': 'TRIANNUAL',
			'Single Issue': 'SINGLE',
			'Back Volume': 'BACKVOL',
			'Single Article': 'ARTICLE'
		};
		var typeMap = {
			'Individual': 'IND',
			'Institutional': 'INST'
		};
		var prefix = nameMap[planName] || 'PLAN';
		var suffix = typeMap[customerType] || 'STD';
		return prefix + '_' + suffix;
	}

	function nextPlanIndex() {
		var maxIdx = -1;
		$plansBody.find('tr.soap-plan-row').each(function() {
			var idx = parseInt($(this).attr('data-index'), 10);
			if (!isNaN(idx) && idx > maxIdx) {
				maxIdx = idx;
			}
		});
		return maxIdx + 1;
	}

	function buildPlanRow(index) {
		return '<tr class="soap-plan-row" data-index="' + index + '">' +
			'<td>' +
				'<select name="soap_subscription_plans[' + index + '][plan_name]" class="form-control soap-plan-name" required="required">' +
					'<option value="Life Membership">Life Membership</option>' +
					'<option value="Annual Membership" selected="selected">Annual Membership</option>' +
					'<option value="Tri-Annual Membership">Tri-Annual Membership</option>' +
					'<option value="Single Issue">Single Issue</option>' +
					'<option value="Back Volume">Back Volume</option>' +
					'<option value="Single Article">Single Article</option>' +
				'</select>' +
			'</td>' +
			'<td>' +
				'<input type="text" name="soap_subscription_plans[' + index + '][plan_code]" class="form-control soap-plan-code" value="' + suggestPlanCode('Annual Membership', 'Individual') + '" maxlength="64" required="required" />' +
			'</td>' +
			'<td>' +
				'<select name="soap_subscription_plans[' + index + '][customer_type]" class="form-control soap-plan-customer-type" required="required">' +
					'<option value="Individual" selected="selected">Individual</option>' +
					'<option value="Institutional">Institutional</option>' +
				'</select>' +
			'</td>' +
			'<td>' +
				'<input type="number" step="0.01" min="0.01" name="soap_subscription_plans[' + index + '][amount]" class="form-control" placeholder="e.g. 1000.00" required="required" />' +
			'</td>' +
			'<td>' +
				'<input type="number" min="1" name="soap_subscription_plans[' + index + '][validity_days]" class="form-control soap-plan-validity" value="365" required="required" />' +
			'</td>' +
			'<td>' +
				'<select name="soap_subscription_plans[' + index + '][active]" class="form-control">' +
					'<option value="1" selected="selected">Active</option>' +
					'<option value="0">Inactive</option>' +
				'</select>' +
			'</td>' +
			'<td class="text-center">' +
				'<button type="button" class="btn btn-sm btn-danger remove-soap-plan-btn" title="Remove plan">&times;</button>' +
			'</td>' +
		'</tr>';
	}

	if ($plansBody.length) {
		$('#add-soap-plan-btn').on('click', function() {
			var idx = nextPlanIndex();
			$plansBody.append(buildPlanRow(idx));
		});

		$plansBody.on('click', '.remove-soap-plan-btn', function() {
			$(this).closest('tr.soap-plan-row').remove();
		});

		$plansBody.on('change', '.soap-plan-name, .soap-plan-customer-type', function() {
			var $row = $(this).closest('tr.soap-plan-row');
			var planName = $row.find('.soap-plan-name').val();
			var customerType = $row.find('.soap-plan-customer-type').val();
			var $codeInput = $row.find('.soap-plan-code');
			if (!$codeInput.data('user-edited')) {
				$codeInput.val(suggestPlanCode(planName, customerType));
			}

			var $validityInput = $row.find('.soap-plan-validity');
			if (planName === 'Life Membership') {
				$validityInput.prop('required', false).attr('placeholder', 'Lifetime');
				if (!$validityInput.data('user-edited')) {
					$validityInput.val('');
				}
			} else {
				$validityInput.prop('required', true).removeAttr('placeholder');
				if ($validityInput.val() === '') {
					$validityInput.val('365');
				}
			}
		});

		$plansBody.on('input', '.soap-plan-validity', function() {
			$(this).data('user-edited', true);
		});

		$plansBody.on('input', '.soap-plan-code', function() {
			$(this).data('user-edited', true);
		});
	}
});
</script>

@endpush

@section('content')
<div class="container">
<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-md-9">
            <div class="card">
                <div class="card-header card-header-primary"><h4 class="card-title">{{ $collection->name }} :: {{ __('Configuration') }}</h4></div>
                <div class="col-md-12 text-right">
                <a href="javascript:window.history.back();" class="btn btn-sm btn-primary" title="Back"><i class="material-icons">arrow_back</i></a>
                </div>

                <div class="card-body">
                    <div class="flash-message">
                    @foreach (['danger', 'warning', 'success', 'info'] as $msg)
                        @if(Session::has('alert-' . $msg))
				<div class="alert alert-<?php echo $msg; ?>">
                        	<button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        	<i class="material-icons">close</i>
                        	</button>
                        	<span>{{ Session::get('alert-' . $msg) }}</span>
                        </div>

                        @endif
                    @endforeach
                    </div>

<form name="column_config_form" action="/collection/{{ $collection->id }}/settings" method="post">
@csrf()
<input type="hidden" name="collection_id" value="{{ $collection->id }}" />
		@php
			$column_config = json_decode($collection->column_config);
			$permissions = \App\Permission::all();
		@endphp
	   	<div class="col-md-12" id="accordion">
		<h4>{{__('Display Columns')}}</h4>
		<div class="form-group row">
           <div class="col-md-3"><input name="type" type="checkbox" value="1" 
			@if(!empty($column_config->type) && $column_config->type == 1) checked="checked" @endif /> {{ __('Type') }}</div>
           <div class="col-md-3"><input name="title" type="checkbox" value="1" 
			@if(!empty($column_config->title) && $column_config->title == 1) checked="checked" @endif /> {{ __('Title') }}</div>
           <div class="col-md-3"><input name="size" type="checkbox" value="1"
			@if(!empty($column_config->size) && $column_config->size == 1) checked="checked" @endif /> {{ __('Size') }}</div>
           <div class="col-md-3"><input name="creation_time" type="checkbox" value="1"
			@if(!empty($column_config->creation_time) && $column_config->creation_time == 1) checked="checked" @endif /> {{ __('Creation time') }}</div>
			@if(!empty($collection->require_approval) && $collection->require_approval == 1)
			<div class="col-md-3"><input name="display_approval_status" type="checkbox" value="1"
            @if(!empty($column_config->display_approval_status) && $column_config->display_approval_status == 1) checked="checked" @endif /> {{ __('Approval Status') }}</div>
			@endif

			@foreach($collection->meta_fields as $m)
			@if($m->type == 'Textarea')
				@continue
			@endif
           <div class="col-md-3"><input name="meta_fields[]" type="checkbox" value="{{ $m->id }}" 
			@if(is_array(@$column_config->meta_fields) && in_array($m->id, $column_config->meta_fields)) checked="checked" @endif /> {{ __($m->label) }}</div>
			@endforeach
		</div>

	<h4>{{__('Search Fields')}}</h4>
	<div class="form-group row">
       {{-- <div class="col-md-3"><input name="title_search" type="checkbox" value="1" 
		@if(!empty($column_config->title_search) && $column_config->title_search == 1) checked="checked" @endif /> {{ __('Title') }}</div> --}}
       <div class="col-md-3"><input name="file_type_search" type="checkbox" value="1" 
		@if(!empty($column_config->file_type_search) && $column_config->file_type_search == 1) checked="checked" @endif /> {{ __('File Type') }}</div>
		@foreach($collection->meta_fields as $m)
           <div class="col-md-3"><input name="meta_fields_search[]" type="checkbox" value="{{ $m->id }}" 
			@if(!empty($column_config->meta_fields_search) && in_array($m->id, $column_config->meta_fields_search)) checked="checked" @endif /> {{ $m->label }}</div>
			@endforeach
		</div>

		<h4>{{__('Default permissions to Authenticated Users')}}</h4>
		<div class="form-group row">
			@foreach($permissions as $p)
			@if ($p->name == 'MAINTAINER')
				@continue
			@endif
           <div class="col-md-3"><input name="auth_user_permissions[]" type="checkbox" value="{{ $p->name }}" 
			@if(!empty($column_config->auth_user_permissions) && in_array($p->name, $column_config->auth_user_permissions)) checked="checked" @endif /> {{ __($p->description) }}</div>
			@endforeach
		</div>

        <h4>{{ __('Document viewer settings')}}</h4>
		<div class="form-group row">
            <div class="col-md-12"><input name="document_viewer_download" type="checkbox" value="1"
            @if(!empty($column_config->document_viewer_download))
                checked="checked"
            @endif /> {{ __('Allow download of documents') }}</div>
            <div class="col-md-12"><input name="document_viewer_empty_fields" type="checkbox" value="1"
            @if(!empty($column_config->document_viewer_empty_fields))
                checked="checked"
            @endif /> {{ __('Display empty meta information fields') }}</div>
            <div class="col-md-12">
                <strong>{{ __('PDF Viewer:') }}</strong>
                <input type="radio" name="pdf_viewer" value="viewerjs" id="viewer_viewerjs" 
                    @if(@$column_config->pdf_viewer == 'viewerjs' || empty($column_config->pdf_viewer)) checked @endif />
                <label for="viewer_viewerjs">{{ __('Default (ViewerJS)') }}</label>
                <input type="radio" name="pdf_viewer" value="dearflip" id="viewer_dearflip" style="margin-left: 15px;"
                    @if(@$column_config->pdf_viewer == 'dearflip') checked @endif />
                <label for="viewer_dearflip">{{ __('DearFlip (Flip Book)') }}</label>
                <input type="radio" name="pdf_viewer" value="pdfjs" id="viewer_pdfjs" style="margin-left: 15px;"
                    @if(@$column_config->pdf_viewer == 'pdfjs') checked @endif />
                <label for="viewer_pdfjs">{{ __('PDF.js (Modern)') }}</label>
            </div>
			<div class="col-md-12" style="margin-top: 12px;">
				<strong>{{ __('PDF.js Auto-Scroll') }}</strong>
				<div class="row" style="margin-top: 8px;">
					<div class="col-md-3">
						<label for="autoscroll_interval">{{ __('Interval (milliseconds)') }}</label>
						<input type="number" class="form-control" name="autoscroll_interval" id="autoscroll_interval" min="1" step="1" value="{{ old('autoscroll_interval', !empty($column_config->autoscroll_interval) ? $column_config->autoscroll_interval : 50) }}" />
					</div>
					<div class="col-md-3">
						<label for="autoscroll_speed">{{ __('Scroll speed (pixels)') }}</label>
						<input type="number" class="form-control" name="autoscroll_speed" id="autoscroll_speed" min="1" step="1" value="{{ old('autoscroll_speed', !empty($column_config->autoscroll_speed) ? $column_config->autoscroll_speed : 1) }}" />
					</div>
					<div class="col-md-12">
						<small class="form-text text-muted">{{ __('These settings are used only by the PDF.js reader. Lower interval means faster updates; higher speed means more pixels per tick.') }}</small>
					</div>
				</div>
			</div>
        </div>

		<h4>{{ __('Security') }}</h4>
		<div class="form-group row">
			<div class="col-md-12">
				<input name="require_two_factor" id="require_two_factor" type="checkbox" value="1"
				@if(!empty($column_config->require_two_factor) && (int)$column_config->require_two_factor === 1) checked="checked" @endif />
				<label for="require_two_factor">{{ __('Require TOTP (Authy/Authenticator app) verification before accessing this collection') }}</label>
			</div>
			<div class="col-md-12">
				<small class="form-text text-muted">{{ __('When enabled, users must verify with their 2FA code once per session for this collection.') }}</small>
			</div>
		</div>

		<h4>{{__('Document Approval')}}</h4>
		<div class="form-group row">
                  <div class="col-md-12"><input type="checkbox" id="display_unapproved_docs" name="display_unapproved_docs" value="1"
                        @if(@$column_config->display_unapproved_docs == 1) checked @endif />{{ __('Display Unapproved Documents') }}
                  </div>
                    <br />
                  <div class="col-md-12"><input type="checkbox" id="display_approval_log" name="display_approval_log" value="1"
                        @if(@$column_config->display_approval_log == 1) checked @endif />{{ __('Display Document Approval Log') }}
                  </div>
                    <br />
                    <div class="col-md-12">
            <strong>{{ __('Document Work Flow') }}</strong>
			<select class="selectsequence" id="selectsequence" name="approved_by[]" multiple style="width:100%;">	
				@if(!empty($column_config->approved_by))
					@foreach($column_config->approved_by as $approver)
						@foreach($roles as $role)
							@if(!empty($column_config->approved_by) && $approver == $role->id)
								<option value="{{ $role->id }}" @if(!empty($column_config->approved_by) && $role->id == $approver) selected @endif>{{ $role->name }}</option>
							@endif
						@endforeach
			        	@endforeach
				@endif
				@foreach($roles as $role)
					@if (empty($column_config->approved_by) || 
					(!empty($column_config->approved_by) 
					&& !in_array($role->id, $column_config->approved_by)))
					<option value="{{ $role->id }}">{{ $role->name }}</option>
					@endif
				@endforeach
			</select>
            </div>
			<div class="col-md-12" style="margin-top: 12px;">
				<strong>{{ __('Approval Status Labels') }}</strong>
				@php
					$approvalStatusLabels = '';
					if (!empty($column_config->approval_status_labels) && is_array($column_config->approval_status_labels)) {
						$approvalStatusLabels = implode("\n", array_map(function ($label) {
							return is_null($label) ? '' : $label;
						}, $column_config->approval_status_labels));
					}
				@endphp
				<textarea class="form-control" name="approval_status_labels_text" rows="4" placeholder="Submitted&#10;Awaiting HoD's approval&#10;Awaiting final approval">{{ $approvalStatusLabels }}</textarea>
				<small class="form-text text-muted">
					{{ __('Add one status label per line in the same order as the workflow roles above. Leave blank to use default labels.') }}
				</small>
			</div>
			<div class="col-md-12" style="margin-top: 12px;">
				<strong>{{ __('Stage-wise Checklist Labels') }}</strong>
				@php
					$approvalChecklistLabels = '';
					if (!empty($column_config->approval_checklist_labels) && is_array($column_config->approval_checklist_labels)) {
						$approvalChecklistLabels = implode("\n", array_map(function ($stageLabels) {
							if (empty($stageLabels) || !is_array($stageLabels)) {
								return '';
							}

							return implode(' | ', array_map(function ($label) {
								return is_null($label) ? '' : $label;
							}, $stageLabels));
						}, $column_config->approval_checklist_labels));
					}
				@endphp
				<textarea class="form-control" name="approval_checklist_labels_text" rows="5" placeholder="Check document title | Verify attachments\nCheck compliance | Confirm final review">{{ $approvalChecklistLabels }}</textarea>
				<small class="form-text text-muted">
					{{ __('Add one line per workflow stage. Separate checklist labels within a stage using | . The number of lines must match the workflow roles above.') }}
				</small>
			</div>
		</div>

		<h4>{{__('Notifications')}}</h4>
		<div class="form-group row">
			<div class="col-md-2 text-right">
				<label for="slack_webhook"><img src="/i/Slack_Mark_Web.png" class="icon"/>{{ __('Slack Webhook') }}</label>
			</div>
			<div class="col-md-10">
				<input type="text" class="form-control" name="slack_webhook" id="slack_webhook" placeholder="{{ __('Slack webhook url') }}" value="@if(!empty($column_config->slack_webhook)) {{ $column_config->slack_webhook }} @endif" />
			</div>

			<div class="col-md-2 text-right">
				<label for="notify_email"><img src="/i/notify_email.png" class="icon"/>{{ __('Send email to') }}</label>
			</div>
			<div class="col-md-10">
				<input type="text" class="form-control" name="notify_email" id="notify_email" placeholder="{{ __('Notification email address') }}" value="@if(!empty($column_config->notify_email)) {{ $column_config->notify_email }} @endif" />
			</div>
		</div>

		@if($collection->type === 'Members Only')
		@php
			$soapPlans = old('soap_subscription_plans', isset($column_config->soap_subscription_plans) && is_array($column_config->soap_subscription_plans) ? $column_config->soap_subscription_plans : []);
			$supportedPlanNames = \App\Services\CollectionSubscriptionService::SUPPORTED_PLAN_NAMES;
			$supportedCustomerTypes = \App\Services\CollectionSubscriptionService::SUPPORTED_CUSTOMER_TYPES;
		@endphp
		<h4>{{ __('SOAP based subscription') }}</h4>
		<div class="form-group row">
			<div class="col-md-12">
				<input type="checkbox" name="soap_subscription_enabled" id="soap_subscription_enabled" value="1"
					@if(!empty($column_config->soap_subscription_enabled) && (int) $column_config->soap_subscription_enabled === 1) checked="checked" @endif />
				<label for="soap_subscription_enabled" style="color: black;">{{ __('Enable subscription workflow for this collection') }}</label>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_application_id" style="color: black;">{{ __('Application ID') }}</label>
				<input type="text" class="form-control" name="soap_subscription_application_id" id="soap_subscription_application_id" value="@if(isset($column_config->soap_subscription_application_id)){{ $column_config->soap_subscription_application_id }}@endif" placeholder="{{ __('e.g. 42 (from SPPU gateway)') }}" />
				<small class="form-text text-muted">{{ __('The ApplicationID assigned by the SPPU payment gateway for this application.') }}</small>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_application_name" style="color: black;">{{ __('Application Name') }}</label>
				<input type="text" class="form-control" name="soap_subscription_application_name" id="soap_subscription_application_name" value="@if(isset($column_config->soap_subscription_application_name)){{ $column_config->soap_subscription_application_name }}@endif" placeholder="{{ __('e.g. OJMS') }}" />
				<small class="form-text text-muted">{{ __('The ApplicationName registered with the SPPU gateway. Leave blank to use the collection name.') }}</small>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_mlc_code" style="color: black;">{{ __('MLC Code (AccountID)') }}</label>
				<input type="text" class="form-control" name="soap_subscription_mlc_code" id="soap_subscription_mlc_code" value="@if(isset($column_config->soap_subscription_mlc_code)){{ $column_config->soap_subscription_mlc_code }}@endif" placeholder="{{ __('e.g. 411049') }}" />
				<small class="form-text text-muted">{{ __('The MLC Code for this journal, passed as AccountID in the SPPU payment XML (e.g. 411049 for IPQ, 411050 for Paramarsha).') }}</small>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_process_code" style="color: black;">{{ __('Process code') }}</label>
				<input type="text" class="form-control" name="soap_subscription_process_code" id="soap_subscription_process_code" value="@if(isset($column_config->soap_subscription_process_code)){{ $column_config->soap_subscription_process_code }}@endif" placeholder="{{ __('e.g. 87') }}" />
			</div>
			<div id="soap-plan-based-pricing-section" class="col-md-12" style="margin-top:15px;">
				<div class="d-flex justify-content-between align-items-center mb-2">
					<h5 style="color: black; font-weight: bold; margin: 0;">{{ __('Subscription Plans (INR)') }}</h5>
					<button type="button" class="btn btn-sm btn-success" id="add-soap-plan-btn">+ {{ __('Add Plan') }}</button>
				</div>
				<small class="form-text text-muted mb-2">{{ __('Configure separate pricing for Individual and Institutional customers. Only Active plans will be shown to subscribers.') }}</small>
				<div class="table-responsive">
					<table class="table table-bordered table-sm" style="background: #fff;">
						<thead>
							<tr>
								<th>{{ __('Plan Name') }}</th>
								<th>{{ __('Plan Code') }}</th>
								<th>{{ __('Customer Type') }}</th>
								<th>{{ __('Amount (INR)') }}</th>
								<th>{{ __('Validity (Days)') }}</th>
								<th>{{ __('Status') }}</th>
								<th class="text-center">{{ __('Action') }}</th>
							</tr>
						</thead>
						<tbody id="soap-plans-tbody">
							@foreach($soapPlans as $idx => $plan)
								@php
									$planArr = is_object($plan) ? (array) $plan : (array) $plan;
									$pName = $planArr['plan_name'] ?? 'Annual Membership';
									$pCode = $planArr['plan_code'] ?? '';
									$pType = $planArr['customer_type'] ?? 'Individual';
									$pAmount = $planArr['amount'] ?? '';
									$pDays = $planArr['validity_days'] ?? 365;
									$pActive = !empty($planArr['active']) ? '1' : '0';
								@endphp
								<tr class="soap-plan-row" data-index="{{ $idx }}">
									<td>
										<select name="soap_subscription_plans[{{ $idx }}][plan_name]" class="form-control soap-plan-name" required="required">
											@foreach($supportedPlanNames as $supportedName)
												<option value="{{ $supportedName }}" @if($pName === $supportedName) selected="selected" @endif>{{ $supportedName }}</option>
											@endforeach
										</select>
									</td>
									<td>
										<input type="text" name="soap_subscription_plans[{{ $idx }}][plan_code]" class="form-control soap-plan-code" value="{{ $pCode }}" maxlength="64" required="required" />
									</td>
									<td>
										<select name="soap_subscription_plans[{{ $idx }}][customer_type]" class="form-control soap-plan-customer-type" required="required">
											@foreach($supportedCustomerTypes as $supportedType)
												<option value="{{ $supportedType }}" @if($pType === $supportedType) selected="selected" @endif>{{ $supportedType }}</option>
											@endforeach
										</select>
									</td>
									<td>
										<input type="number" step="0.01" min="0.01" name="soap_subscription_plans[{{ $idx }}][amount]" class="form-control" value="{{ $pAmount }}" required="required" />
									</td>
									@php
										$pDays = array_key_exists('validity_days', $planArr) ? $planArr['validity_days'] : 365;
									@endphp
									<td>
										<input type="number" min="1" name="soap_subscription_plans[{{ $idx }}][validity_days]" class="form-control soap-plan-validity" value="{{ $pDays }}" @if($pName === 'Life Membership') placeholder="{{ __('Lifetime') }}" @else required="required" @endif />
									</td>
									<td>
										<select name="soap_subscription_plans[{{ $idx }}][active]" class="form-control">
											<option value="1" @if($pActive === '1') selected="selected" @endif>{{ __('Active') }}</option>
											<option value="0" @if($pActive === '0') selected="selected" @endif>{{ __('Inactive') }}</option>
										</select>
									</td>
									<td class="text-center">
										<button type="button" class="btn btn-sm btn-danger remove-soap-plan-btn" title="Remove plan">&times;</button>
									</td>
								</tr>
							@endforeach
						</tbody>
					</table>
				</div>
			</div>
			<div class="col-md-4" style="margin-top:10px;">
				<label for="soap_subscription_volume_field_id" style="color: black;">{{ __('Volume Metadata Field') }}</label>
				<select class="form-control" name="soap_subscription_volume_field_id" id="soap_subscription_volume_field_id">
					<option value="">{{ __('Auto-detect (Volume)') }}</option>
					@foreach($collection->meta_fields as $metaField)
						<option value="{{ $metaField->id }}" @if(isset($column_config->soap_subscription_volume_field_id) && (int) $column_config->soap_subscription_volume_field_id === (int) $metaField->id) selected="selected" @endif>{{ $metaField->label }}</option>
					@endforeach
				</select>
			</div>
			<div class="col-md-4" style="margin-top:10px;">
				<label for="soap_subscription_issue_field_id" style="color: black;">{{ __('Issue Metadata Field') }}</label>
				<select class="form-control" name="soap_subscription_issue_field_id" id="soap_subscription_issue_field_id">
					<option value="">{{ __('Auto-detect (Issue)') }}</option>
					@foreach($collection->meta_fields as $metaField)
						<option value="{{ $metaField->id }}" @if(isset($column_config->soap_subscription_issue_field_id) && (int) $column_config->soap_subscription_issue_field_id === (int) $metaField->id) selected="selected" @endif>{{ $metaField->label }}</option>
					@endforeach
				</select>
			</div>
			<div class="col-md-4" style="margin-top:10px;">
				<label for="soap_subscription_item_delivery" style="color: black;">{{ __('Item Access Mode') }}</label>
				@php $itemDelivery = $column_config->soap_subscription_item_delivery ?? 'read_only'; @endphp
				<select class="form-control" name="soap_subscription_item_delivery" id="soap_subscription_item_delivery">
					<option value="read_only" @if($itemDelivery !== 'download') selected="selected" @endif>{{ __('Read-Only Online Viewer (No Download)') }}</option>
					<option value="download" @if($itemDelivery === 'download') selected="selected" @endif>{{ __('Allow Download') }}</option>
				</select>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_sequence_length" style="color: black;">{{ __('Challan sequence length') }}</label>
				<input type="number" class="form-control" name="soap_subscription_sequence_length" id="soap_subscription_sequence_length" value="@if(isset($column_config->soap_subscription_sequence_length)){{ $column_config->soap_subscription_sequence_length }}@else{{ 5 }}@endif" min="1" />
			</div>
			<div class="col-md-12" style="margin-top:10px;">
				<label for="soap_subscription_challan_template" style="color: black;">{{ __('Challan template') }}</label>
				<textarea class="form-control" name="soap_subscription_challan_template" id="soap_subscription_challan_template" rows="3" placeholder="year + process_code + month + sequence">@if(isset($column_config->soap_subscription_challan_template)){{ $column_config->soap_subscription_challan_template }}@endif</textarea>
				<small class="form-text text-muted">{{ __('Available tokens: year, process_code, month, sequence, amount, collection_id, subscription_id') }}</small>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_payment_uri" style="color: black;">{{ __('Payment URI') }}</label>
				<input type="text" class="form-control" name="soap_subscription_payment_uri" id="soap_subscription_payment_uri" value="@if(isset($column_config->soap_subscription_payment_uri)){{ $column_config->soap_subscription_payment_uri }}@endif" placeholder="{{ __('Gateway payment URL') }}" />
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_reconciliation_uri" style="color: black;">{{ __('Reconciliation URI') }}</label>
				<input type="text" class="form-control" name="soap_subscription_reconciliation_uri" id="soap_subscription_reconciliation_uri" value="@if(isset($column_config->soap_subscription_reconciliation_uri)){{ $column_config->soap_subscription_reconciliation_uri }}@endif" placeholder="{{ __('Gateway callback / reconciliation URL') }}" />
			</div>
			<div class="col-md-12" style="margin-top:10px;">
				<label for="soap_subscription_notification_email" style="color: black;">{{ __('Notification email') }}</label>
				<input type="text" class="form-control" name="soap_subscription_notification_email" id="soap_subscription_notification_email" value="@if(isset($column_config->soap_subscription_notification_email)){{ $column_config->soap_subscription_notification_email }}@endif" placeholder="{{ __('Comma separated email addresses') }}" />
			</div>

			<div class="col-md-12" style="margin-top:20px;">
				<h5 style="color: black; font-weight: bold; border-bottom: 1px solid #e0e0e0; padding-bottom: 5px;">{{ __('Finance Service Integration (MKCL / University Finance Department)') }}</h5>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_finance_uri" style="color: black;">{{ __('Finance Service URL') }}</label>
				<input type="text" class="form-control" name="soap_subscription_finance_uri" id="soap_subscription_finance_uri" value="@if(isset($column_config->soap_subscription_finance_uri)){{ $column_config->soap_subscription_finance_uri }}@endif" placeholder="https://mkclreconcile.unipune.ac.in/Service.svc" />
				<small class="form-text text-muted">{{ __('Finance Challan Submission SOAP Service URL (default: https://mkclreconcile.unipune.ac.in/Service.svc).') }}</small>
			</div>
			<div class="col-md-6" style="margin-top:10px;">
				<label for="soap_subscription_finance_key" style="color: black;">{{ __('Finance Encryption Key') }}</label>
				<input type="text" class="form-control" name="soap_subscription_finance_key" id="soap_subscription_finance_key" value="@if(isset($column_config->soap_subscription_finance_key)){{ $column_config->soap_subscription_finance_key }}@endif" placeholder="d709ie08dn2dg4201fi1" />
				<small class="form-text text-muted">{{ __('Static Encryption Key for Base64 token authentication (default: d709ie08dn2dg4201fi1).') }}</small>
			</div>
			<div class="col-md-4" style="margin-top:10px;">
				<label for="soap_subscription_college_code" style="color: black;">{{ __('College / Dept Code') }}</label>
				<input type="text" class="form-control" name="soap_subscription_college_code" id="soap_subscription_college_code" value="@if(isset($column_config->soap_subscription_college_code)){{ $column_config->soap_subscription_college_code }}@endif" placeholder="1042" />
			</div>
			<div class="col-md-4" style="margin-top:10px;">
				<label for="soap_subscription_college_name" style="color: black;">{{ __('College / Dept Name') }}</label>
				<input type="text" class="form-control" name="soap_subscription_college_name" id="soap_subscription_college_name" value="@if(isset($column_config->soap_subscription_college_name)){{ $column_config->soap_subscription_college_name }}@endif" placeholder="{{ __('e.g. SPPU Department') }}" />
			</div>
			<div class="col-md-4" style="margin-top:10px;">
				<label for="soap_subscription_acad_year" style="color: black;">{{ __('Academic Year (Optional)') }}</label>
				<input type="text" class="form-control" name="soap_subscription_acad_year" id="soap_subscription_acad_year" value="@if(isset($column_config->soap_subscription_acad_year)){{ $column_config->soap_subscription_acad_year }}@endif" placeholder="{{ __('e.g. 2026-27 (auto if blank)') }}" />
			</div>

			<div class="col-md-12" style="margin-top:15px;">
				<small class="form-text text-muted">{{ __('When enabled, a challan is generated, registered with the University Finance Service before redirecting to the Online Payment Gateway, and automatically updated with the permanent GL breakdown upon successful payment.') }}</small>
			</div>
		</div>
		@endif

		<h4>{{ __('IMAP Settings (Map an email address to this collection)')}}</h4>
		<div class="form-group">
		<p>{{ __('Attachments sent to this email address will be automatically imported into your collection. You may need the help of your IT staff to fill out the following details.') }}</p>
			<div class="row">
				<div class="col-md-2 text-right">
					<label for="email_address">{{ __('Email address') }}</label>
				</div>
				<div class="col-md-10">
					<input type="text" class="form-control" name="email_address" id="email_address" placeholder="{{ __('e.g. knowledge@yourdomain.com') }}" value="@if(!empty($mailbox->address)) {{ $mailbox->address }} @endif" />
				</div>
			</div>
		@php
			$creds = false;
			if(!empty($mailbox->credentials)){
				$creds = json_decode($mailbox->credentials);
			}
		@endphp
			<div class="row">
				<div class="col-md-2">
					<label for="imap_server">{{ __('IMAP server') }}</label>
				</div>
				<div class="col-md-10">
					<input type="text" class="form-control" name="imap_server" id="imap_server" value="@if($creds) {{ $creds->server_address }} @endif" />
				</div>
			</div>
			<div class="row">
				<div class="col-md-2">
					<label for="server_port">{{ __('Port') }}</label>
				</div>
				<div class="col-md-10">
					<input type="text" class="form-control" name="server_port" id="server_port" value="@if($creds) {{ $creds->server_port }} @endif" />
				</div>
			</div>
			<div class="row">
				<div class="col-md-2">
					<label for="security">{{ __('SSL/TLS') }}</label>
				</div>
				<div class="col-md-10">
					<select name="security" class="selectpicker" id="security">
						<option value="">{{ __('Security') }}</option>
						<option value="ssl" @if($creds && $creds->security == 'ssl') {{ 'selected' }} @endif>SSL</option>
						<option value="tls" @if($creds && $creds->security == 'tls') {{ 'selected' }} @endif>TLS</option>
					</select>
				</div>
			</div>
			<div class="row">
				<div class="col-md-2">
					<label for="username">{{ __('Username') }}</label>
				</div>
				<div class="col-md-4">
					<input type="text" name="username" id="username" value="@if($creds) {{ $creds->username }} @endif" />
				</div>
				<div class="col-md-2">
					<label for="password">{{ __('Password') }}</label>
				</div>
				<div class="col-md-4">
					<input type="password" name="password" id="password" value="@if($creds) {{ $creds->password }} @endif" />
				</div>
			</div>
			<div class="row">
			</div>
		</div>


		<h4>{{ __('Display Templates') }}</h4>
		<div class="form-group row">
			<div class="col-md-12" style="margin-bottom:10px;">
				<strong>{{ __('Template Display Mode') }}</strong><br />
				<label style="margin-right:20px;">
					<input type="radio" name="use_custom_template" value="0"
						@if(empty($column_config->use_custom_template) || $column_config->use_custom_template == 0) checked @endif />
					{{ __('Default display') }}
				</label>
				<label>
					<input type="radio" name="use_custom_template" value="1"
						@if(!empty($column_config->use_custom_template) && $column_config->use_custom_template == 1) checked @endif />
					{{ __('Custom template display') }}
				</label>
				<p class="text-muted" style="font-size:0.85em; margin-top:5px;">
					{{ __('Default display applies for new collections. Switch to custom template to control the HTML layout of search results and document detail pages.') }}
				</p>
			</div>

			<div class="col-md-12" id="template-editors" style="@if(empty($column_config->use_custom_template) || $column_config->use_custom_template == 0) display:none; @endif">
				<div class="row" style="margin-bottom:15px;">
					<div class="col-md-12">
						<label><strong>{{ __('Search Result Template') }}</strong></label>
						<p class="text-muted" style="font-size:0.85em;">
							{{ __('HTML template for each row in the search results list.') }}<br />
							{{ __('Available tokens:') }}
					<code>@{{title}}</code>,
					<code>@{{type}}</code>,
					<code>@{{size}}</code>,
					<code>@{{date}}</code>,
					<code>@{{link}}</code>,
					<code>@{{icon_url}}</code>,
					<code>@{{meta_FIELDLABEL}}</code>
						</p>
						<textarea name="search_result_template_html" class="form-control" rows="8"
						placeholder="e.g. &lt;div class=&quot;sr-item&quot;&gt;&lt;a href=&quot;@{{link}}&quot;&gt;&lt;strong&gt;@{{title}}&lt;/strong&gt;&lt;/a&gt;&lt;span class=&quot;meta&quot;&gt;@{{date}}&lt;/span&gt;&lt;/div&gt;">{{ !empty($search_result_template) ? $search_result_template->html_code : '' }}</textarea>
					</div>
				</div>
				<div class="row">
					<div class="col-md-12">
						<label><strong>{{ __('Details Page Template') }}</strong></label>
						<p class="text-muted" style="font-size:0.85em;">
							{{ __('HTML template for the document details page showing meta information and the download link.') }}<br />
							{{ __('Available tokens:') }}
					<code>@{{title}}</code>,
					<code>@{{type}}</code>,
					<code>@{{size}}</code>,
					<code>@{{date}}</code>,
					<code>@{{link}}</code>,
					<code>@{{icon_url}}</code>,
					<code>@{{meta_FIELDLABEL}}</code>
						</p>
						<textarea name="details_page_template_html" class="form-control" rows="8"
						placeholder="e.g. &lt;div class=&quot;doc-detail&quot;&gt;&lt;h2&gt;@{{title}}&lt;/h2&gt;&lt;p&gt;@{{meta_Description}}&lt;/p&gt;&lt;a href=&quot;@{{link}}&quot;&gt;Download&lt;/a&gt;&lt;/div&gt;">{{ !empty($details_page_template) ? $details_page_template->html_code : '' }}</textarea>
					</div>
				</div>
			</div>
		</div>

		<h4>{{ __('Display of search results') }}</h4>
		<div class="form-group row">
			<div class="col-md-12">
				<input type="checkbox" name="expand_highlights_by_default" id="expand_highlights_by_default" value="1"
					@if(!empty($column_config->expand_highlights_by_default)) checked="checked" @endif />
				<label for="expand_highlights_by_default">{{ __('Expand highlights by default') }}</label>
			</div>
			<div class="form-group row align-items-center" style="width:100%;margin-top:10px;">
				<div class="col-md-3 text-right">
					<label for="fixed_columns_left" class="col-form-label">{{ __('Fixed columns left') }}</label>
				</div>
				<div class="col-md-3">
					<input type="number" class="form-control" name="fixed_columns_left" id="fixed_columns_left" min="0" value="{{ @$column_config->fixed_columns_left ?? 0 }}" />
				</div>
				<div class="col-md-3 text-right">
					<label for="fixed_columns_right" class="col-form-label">{{ __('Fixed columns right') }}</label>
				</div>
				<div class="col-md-3">
					<input type="number" class="form-control" name="fixed_columns_right" id="fixed_columns_right" min="0" value="{{ @$column_config->fixed_columns_right ?? 0 }}" />
				</div>
			</div>
			<div class="col-md-12">
				<input type="checkbox" name="show_word_cloud" id="show_word_cloud" value="1"
					@if(!empty($column_config->show_word_cloud)) checked="checked" @endif />
				<label for="show_word_cloud">{{ __('Show word cloud') }}</label>
			</div>
			<div class="col-md-12">
				<input type="checkbox" name="show_audit_trail" id="show_audit_trail" value="1"
					@if(!empty($column_config->show_audit_trail)) checked="checked" @endif />
				<label for="show_audit_trail">{{ __('Show audit trail') }}</label>
			</div>
		</div>

		<h4>{{ __('Comments & Annotations') }}</h4>
		<div class="form-group row">
			<div class="col-md-12">
				<input type="checkbox" name="comments_enabled" id="comments_enabled" value="1"
					@if(!empty($column_config->comments_enabled) && $column_config->comments_enabled == 1) checked="checked" @endif />
				<label for="comments_enabled">{{ __('Enable comments on documents') }}</label>
			</div>
			<div class="col-md-12" style="margin-top: 6px;">
				<small class="form-text text-muted">
					{{ __('When enabled, authenticated users can post comments on any document in this collection. When disabled, the comment section is hidden entirely.') }}
				</small>
			</div>
		</div>

		</div>
<div class="form-group row mb-0">
    <div class="col-md-9 offset-md-4">
        <button type="submit" class="btn btn-primary"> {{ __('Save') }} </button>
    </div>
</div>

</form>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
@endsection
