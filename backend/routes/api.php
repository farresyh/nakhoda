<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\KnowledgeCategoryController;
use App\Http\Controllers\KnowledgeItemController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RetrievalController;
use App\Http\Controllers\SourceDocumentController;
use App\Http\Controllers\SystemSettingController;
use Illuminate\Support\Facades\Route;

// Public — frontend calls GET /sanctum/csrf-cookie before this (ADR-003).
Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Phase 4 (docs/prd.md §10) — agent + leader accessible, not
    // leader-only, unlike everything else in this file so far.
    Route::post('/retrieve', [RetrievalController::class, 'retrieve']);
    Route::get('/system-settings', [SystemSettingController::class, 'show']);
    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations', [ConversationController::class, 'store']);
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
    Route::put('/conversations/{conversation}', [ConversationController::class, 'update']);
    Route::delete('/conversations/{conversation}', [ConversationController::class, 'destroy']);
    Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store']);
    Route::put('/messages/{message}', [MessageController::class, 'update']);
    Route::post('/messages/{message}/sources', [MessageController::class, 'storeSources']);
    Route::post('/messages/{message}/feedback', [MessageController::class, 'storeFeedback']);

    // Leader/Admin Portal (AUTH-2) — USER-1..USER-5.
    Route::middleware('leader')->prefix('leader')->group(function () {
        Route::get('/agents', [AgentController::class, 'index']);
        Route::post('/agents', [AgentController::class, 'store']);
        Route::put('/agents/{agent}', [AgentController::class, 'update']);
        Route::post('/agents/{agent}/deactivate', [AgentController::class, 'deactivate']);
        Route::post('/agents/{agent}/reactivate', [AgentController::class, 'reactivate']);

        // PROD-1, PROD-2.
        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::post('/products/{product}/activate', [ProductController::class, 'activate']);
        Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate']);

        // PROD-3.
        Route::get('/knowledge-categories', [KnowledgeCategoryController::class, 'index']);
        Route::post('/knowledge-categories', [KnowledgeCategoryController::class, 'store']);
        Route::put('/knowledge-categories/{knowledgeCategory}', [KnowledgeCategoryController::class, 'update']);
        Route::post('/knowledge-categories/reorder', [KnowledgeCategoryController::class, 'reorder']);
        Route::post('/knowledge-categories/{knowledgeCategory}/activate', [KnowledgeCategoryController::class, 'activate']);
        Route::post('/knowledge-categories/{knowledgeCategory}/deactivate', [KnowledgeCategoryController::class, 'deactivate']);

        // KNOW-1, KNOW-2, KNOW-7. Lifecycle transitions (publish/unpublish/archive/restore) are a separate controller.
        Route::get('/knowledge-items', [KnowledgeItemController::class, 'index']);
        Route::post('/knowledge-items', [KnowledgeItemController::class, 'store']);
        Route::get('/knowledge-items/{knowledgeItem}', [KnowledgeItemController::class, 'show']);
        Route::get('/knowledge-items/{knowledgeItem}/versions', [KnowledgeItemController::class, 'versions']);
        Route::put('/knowledge-items/{knowledgeItem}', [KnowledgeItemController::class, 'update']);
        Route::delete('/knowledge-items/{knowledgeItem}', [KnowledgeItemController::class, 'destroy']);
        Route::post('/knowledge-items/{knowledgeItem}/publish', [KnowledgeItemController::class, 'publish']);
        Route::post('/knowledge-items/{knowledgeItem}/unpublish', [KnowledgeItemController::class, 'unpublish']);
        Route::post('/knowledge-items/{knowledgeItem}/archive', [KnowledgeItemController::class, 'archive']);
        Route::post('/knowledge-items/{knowledgeItem}/restore', [KnowledgeItemController::class, 'restore']);
        Route::delete('/knowledge-items/{knowledgeItem}/pending-version', [KnowledgeItemController::class, 'discardPendingVersion']);
        // DOC-9 + the one new DOC-5 action (docs/adr.md ADR-022 #4).
        Route::get('/knowledge-items/{knowledgeItem}/similar', [KnowledgeItemController::class, 'similar']);
        Route::post('/knowledge-items/{knowledgeItem}/merge-into/{target}', [KnowledgeItemController::class, 'mergeInto']);

        // DOC-1..DOC-3, DOC-8 (docs/adr.md ADR-022). AI-suggestion (Tier 2) has
        // no route here — it's a Next.js concern per ADR-004/ADR-022 #5.
        Route::get('/source-documents', [SourceDocumentController::class, 'index']);
        Route::get('/source-documents/{sourceDocument}', [SourceDocumentController::class, 'show']);
        Route::post('/source-documents/upload', [SourceDocumentController::class, 'storeUpload']);
        Route::post('/source-documents/paste', [SourceDocumentController::class, 'storePaste']);
        Route::post('/source-documents/{sourceDocument}/retry', [SourceDocumentController::class, 'retry']);
    });
});
