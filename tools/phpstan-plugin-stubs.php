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

namespace {
	function fluent_cart_add_log( $title, $content = '', $status = 'info', $otherInfo = [] ) {}
}
