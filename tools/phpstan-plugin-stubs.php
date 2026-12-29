<?php
/**
 * Signatures des extensions optionnelles, pour PHPStan uniquement (jamais chargé ni livré).
 * Vérifiées sur Fluent Forms 7.0.1 et FluentCart 2.3.5.
 */

namespace FluentForm\App\Helpers {
	class Helper {
		public static function getMutableEntryStatuses( $formId = null, $entryId = null ) {}
	}
}

namespace FluentForm\App\Modules\Acl {
	class Acl {
		public static function hasPermission( $permissions, $formId = false ) {}
	}
}

namespace FluentForm\App\Services\Form {
	class FormService {
		public function update( $attributes = [] ) {}
	}
}

namespace FluentForm\App\Services\Submission {
	class SubmissionService {
		public function updateStatus( $attributes = [] ) {}
		public function storeNote( $entryId, $attributes = [] ) {}
	}
}

namespace FluentCart\App\Services\Permission {
	class PermissionManager {
		public static function hasPermission( $permissions ) {}
	}
}

namespace FluentCommunity\Framework\Http\Request {
	class Request {
		public function __construct( $app, $get = [], $post = [] ) {}
		public function getContent() {}
	}
}

namespace {
	function fluentCommunityApp( $module = null ) { return new \stdClass(); }

	function get_field_objects( $post_id = false, $format_value = true ) { return []; }
	function tribe_get_events( $args = [], $full = false ) { return []; }
	class ActionScheduler_Store {
		public static function instance() { return new self(); }
		public function action_counts() { return []; }
	}

	function fluent_cart_add_log( $title, $content = '', $status = 'info', $otherInfo = [] ) {}
}
