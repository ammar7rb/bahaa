<?php

namespace App\Http\Controllers\Admin\HelpAndSupport;

use App\Contracts\Repositories\SupportTicketConvRepositoryInterface;
use App\Contracts\Repositories\SupportTicketRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\SupportTicketRequest;
use App\Repositories\SupportTicketRepository;
use App\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use App\Models\SupportTicket;
use App\Services\CustomerActivationService;

class SupportTicketController extends BaseController
{
    /**
     * @param SupportTicketRepository $supportTicketRepo
     */
    public function __construct(
        private readonly SupportTicketRepositoryInterface $supportTicketRepo,
        private readonly SupportTicketConvRepositoryInterface $supportTicketConvRepo,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return \Illuminate\Contracts\View\View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $tickets = $this->supportTicketRepo->getListWhere(
            orderBy: ['updated_at' => 'desc'],
            searchValue: $request->get('searchValue'),
            filters: ['priority' => $request['priority'], 'status' => $request['status'], 'purpose' => $request['purpose'], 'archived' => $request->input('archived', 'active')],
            relations: ['customer'],
            dataLimit: getWebConfig('pagination_limit')
        );
        return view('admin-views.support-ticket.view', compact('tickets'));
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $ticket = $this->supportTicketRepo->getFirstWhere(params:['id' => $request['id']]);
        abort_unless($ticket, 404);
        $status = $ticket['status'] == 'open' ? 'close' : 'open';
        $this->supportTicketRepo->update(id: $ticket['id'], data: [
            'status' => $status,
            'closed_at' => $status === 'close' ? now() : null,
            'archived_at' => $status === 'open' ? null : $ticket->archived_at,
        ]);

        return response()->json(['message' => translate('Support_ticket_status_updated')]);
    }

    public function getView($id): View
    {
        $supportTicket = $this->supportTicketRepo->getListWhere(filters: ['id'=>$id], relations: ['conversations'], dataLimit: 'all');
        abort_if($supportTicket->isEmpty(), 404);
        $ticket = $supportTicket->first();
        app(\App\Services\AdminWorkspaceService::class)->markTicketRead((int) $ticket->id, (int) ($ticket->conversations->max('id') ?? 0));
        return view('admin-views.support-ticket.singleView', compact('supportTicket'));
    }

    /** Polling endpoint used by the administrative support workspace. */
    /** The administration opens a conversation with a customer (e.g. an order waiting for a package). */
    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => 'required|integer|exists:users,id',
            'subject' => 'required|string|max:100',
            'message' => 'required|string|max:189',
        ], ['message.max' => 'الرسالة الأولى بحد أقصى 189 حرفًا؛ يمكنك المتابعة برسائل أخرى داخل المحادثة.']);
        $ticket = \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            $ticket = \App\Models\SupportTicket::create(['customer_id' => (int) $data['customer_id'], 'subject' => trim($data['subject']),
                'type' => 'admin_message', 'priority' => 'normal', 'description' => 'رسالة من إدارة سيجما: '.trim($data['subject']),
                'status' => 'open', 'attachment' => []]);
            // Creating the admin reply notifies the customer (SupportTicketConv::created).
            \App\Models\SupportTicketConv::create(['support_ticket_id' => $ticket->id, 'admin_id' => (int) auth('admin')->id(),
                'admin_message' => trim($data['message']), 'attachment' => []]);
            return $ticket;
        });
        ToastMagic::success('تم فتح المحادثة وإرسال الرسالة للعميل.');
        return redirect()->route('admin.support-ticket.singleTicket', $ticket->id);
    }

    /**
     * One payload for the page and the live chat. The ticket's own description is the
     * customer's first message, so it is shown as the first bubble with its attachments.
     */
    public function chatPayload(SupportTicket $ticket): array
    {
        $ticket->loadMissing(['conversations' => fn ($query) => $query->orderBy('id')]);
        $files = fn ($urls) => collect($urls ?? [])->map(fn ($file) => ['url' => is_array($file) ? ($file['path'] ?? null) : null,
            'name' => is_array($file) ? ($file['key'] ?? null) : null])->filter(fn ($file) => $file['url'])->values()->all();
        $messages = collect();
        if (trim((string) $ticket->description) !== '' && $ticket->type !== 'admin_message') {
            $messages->push(['id' => 'ticket-'.$ticket->id, 'sender_type' => 'customer', 'body' => \App\Models\Contact::humanize($ticket->description),
                'created_at' => $ticket->created_at?->toIso8601String(), 'attachments' => $files($ticket->attachment_full_url ?? [])]);
        }
        foreach ($ticket->conversations as $conversation) {
            $messages->push(['id' => $conversation->id, 'sender_type' => $conversation->admin_id ? 'admin' : 'customer',
                'body' => $conversation->admin_message ?: $conversation->customer_message,
                'created_at' => $conversation->created_at?->toIso8601String(), 'attachments' => $files($conversation->attachment_full_url ?? [])]);
        }
        return ['ticket_id' => $ticket->id, 'status' => $ticket->status === 'close' ? 'open' : $ticket->status, 'messages' => $messages->values()->all()];
    }

    public function messages(int $id): JsonResponse
    {
        $ticket = SupportTicket::query()->with(['conversations' => fn ($query) => $query->orderBy('id')])->findOrFail($id);
        app(\App\Services\AdminWorkspaceService::class)->markTicketRead((int) $ticket->id, (int) ($ticket->conversations->max('id') ?? 0));

        return response()->json($this->chatPayload($ticket));
    }

    public function print(int $id): View
    {
        $ticket = SupportTicket::query()
            ->with(['customer', 'conversations.adminInfo'])
            ->findOrFail($id);

        return view('admin-views.support-ticket.print', compact('ticket'));
    }

    public function reply(SupportTicketRequest $request, SupportTicketService $supportTicketService): RedirectResponse|JsonResponse
    {
        $ticket = $this->supportTicketRepo->getFirstWhere(params: ['id' => $request['id']]);
        if (!$ticket || $ticket->archived_at) {
            if ($request->expectsJson()) return response()->json(['message' => translate('Invalid_ticket')], 404);
            ToastMagic::warning(translate('Invalid_ticket'));
            return back();
        }
        if ($request['media'] == null && $request['replay'] == null) {
            if ($request->expectsJson()) return response()->json(['message' => translate('type_something')], 422);
            ToastMagic::warning(translate('type_something').'!');
            return back();
        }
        if ($request['replay'] && mb_strlen($request['replay']) > 189) {
            if ($request->expectsJson()) return response()->json(['message' => translate('you_cannot_send_more_than_189_characters_text_!')], 422);
            ToastMagic::warning(translate('you_cannot_send_more_than_189_characters_text_!'));
            return back();
        }
        $request->merge(['adminId' => (int) auth('admin')->id()]);
        $dataArray = $supportTicketService->getAddData(request: $request);
        $this->supportTicketConvRepo->add(data: $dataArray);
        $this->supportTicketRepo->update(id: $request['id'], data: ['status' => 'open', 'closed_at' => null, 'archived_at' => null]);
        if ($request->expectsJson()) {
            return $this->messages((int) $request['id']);
        }
        return back();
    }

    public function activationDecision(Request $request, int $id, CustomerActivationService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject,request_completion',
            'note' => 'nullable|string|max:1000',
        ]);

        $service->decide(
            SupportTicket::query()->with('customer')->findOrFail($id),
            $data['decision'],
            $data['note'] ?? null,
            (int) auth('admin')->id(),
        );

        ToastMagic::success(translate('customer_activation_decision_saved'));
        return back();
    }

}
