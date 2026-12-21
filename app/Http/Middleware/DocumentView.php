<?php

namespace App\Http\Middleware;

use Closure;

class DocumentView
{
    use EnforcesCollectionTwoFactor;

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $document = \App\Document::find($request->route('document_id'));
    if($document){
        $twoFactorRedirect = $this->enforceCollectionTwoFactor($request, (int) $document->collection_id);
        if ($twoFactorRedirect) {
            return $twoFactorRedirect;
        }
    }
	if($document && $document->collection->content_type == 'Uploaded documents'){ // restriction only for Uploaded documents
        $document = \App\Document::find($request->document_id);
		$user = $request->user();

        $hasCollectionView = ($user && $user->hasPermission($document->collection->id, 'VIEW'))
            || $document->created_by == @$user->id;

        if($document->collection->type != 'Public' && !$hasCollectionView) {
            $subscriptionService = app(\App\Services\CollectionSubscriptionService::class);
            if ($subscriptionService->userHasDocumentAccess($user, $document)) {
                if ($subscriptionService->isReadOnlyItemAccess($document->collection)) {
                    $request->attributes->set('item_read_only', true);
                }
            } else {
                abort(403, 'Forbidden');
            }
        }
	}
        return $next($request);
    }
}
