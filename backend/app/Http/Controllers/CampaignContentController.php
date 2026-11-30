<?php

namespace App\Http\Controllers;

use App\Domain\Campaign\CampaignBlocked;
use App\Domain\Campaign\CampaignService;
use App\Domain\Content\ContentPreview;
use App\Domain\Content\MessageRenderer;
use App\Domain\Llm\LlmUnavailable;
use App\Enums\Channel;
use App\Http\ApiError;
use App\Http\ContentInput;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\StreamedEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignContentController extends Controller
{
    /**
     * Writes a channel's content with the LLM and streams it as Server-Sent Events (D-13, D-81): `attempt` when a try
     * starts, `delta` for each piece of text, then `done` with the campaign or `error` with a code and parameters.
     * Problems found before the stream starts are ordinary JSON errors.
     */
    public function generate(Campaign $campaign, string $channel, CampaignService $campaigns): StreamedResponse|JsonResponse
    {
        $selected = $this->channel($campaign, $channel);

        if ($selected instanceof JsonResponse) {
            return $selected;
        }

        return response()->eventStream(function () use ($campaign, $selected, $campaigns) {
            $events = $campaigns->generateContent($campaign, $selected);

            try {
                foreach ($events as $event) {
                    yield new StreamedEvent($event->name, $event->data);
                }

                $generation = $events->getReturn();
            } catch (LlmUnavailable $e) {
                yield new StreamedEvent('error', ['code' => 'llm_unavailable', 'params' => ['reason' => $e->reason]]);

                return;
            } catch (CampaignBlocked $e) {
                // The campaign was approved while Claude was writing (D-84).
                yield new StreamedEvent('error', ['code' => $e->errorCode, 'params' => $e->params]);

                return;
            }

            if (! $generation->isSuccessful()) {
                yield new StreamedEvent('error', [
                    'code' => $generation->failure,
                    'params' => $generation->errors === [] ? new \stdClass : ['errors' => $generation->errors],
                ]);

                return;
            }

            yield new StreamedEvent('done', ['campaign' => (new CampaignResource($campaign->refresh()))->resolve()]);
        }, endStreamWith: null);
    }

    /**
     * Stores content the marketer edited; it must pass the same checks as generated content.
     */
    public function update(Request $request, Campaign $campaign, string $channel, CampaignService $campaigns): CampaignResource|JsonResponse
    {
        $selected = $this->channel($campaign, $channel);
        $fields = ContentInput::from($request);

        if ($selected instanceof JsonResponse) {
            return $selected;
        }

        if ($fields === null) {
            return ContentInput::missing();
        }

        $errors = $campaigns->updateContent($campaign, $selected, $fields);

        return $errors === [] ? new CampaignResource($campaign->refresh()) : ContentInput::invalid($errors);
    }

    /**
     * Unsaved fields rendered for a sample recipient, with the check against every recipient (D-07, D-31). The
     * optional `customer_id` picks the sample; it must be in the channel's audience.
     */
    public function preview(Request $request, Campaign $campaign, string $channel, ContentPreview $preview): JsonResponse
    {
        $selected = $this->channel($campaign, $channel);
        $fields = ContentInput::from($request);

        if ($selected instanceof JsonResponse) {
            return $selected;
        }

        if ($fields === null) {
            return ContentInput::missing();
        }

        $sample = null;

        if ($request->filled('customer_id')) {
            $sample = $preview->recipient($campaign, $selected, (int) $request->input('customer_id'));

            if ($sample === null) {
                return ApiError::response('recipient_not_in_audience', ['customer_id' => (int) $request->input('customer_id')]);
            }
        }

        $result = $preview->preview($campaign, $selected, $fields, $sample);

        return isset($result['errors']) ? ContentInput::invalid($result['errors']) : response()->json(['data' => $result]);
    }

    /**
     * The stored email rendered as the HTML a recipient would get, for viewing in the browser or an iframe (D-32).
     */
    public function emailPreview(Request $request, Campaign $campaign, CampaignService $campaigns, ContentPreview $preview, MessageRenderer $renderer): Response|JsonResponse
    {
        $selected = $this->channel($campaign, Channel::Email->value);

        if ($selected instanceof JsonResponse) {
            return $selected;
        }

        $content = $campaigns->content($campaign, Channel::Email);

        if ($content === null) {
            return ApiError::response('content_not_found', ['channel' => Channel::Email->value], 404);
        }

        $sample = $request->filled('customer_id')
            ? $preview->recipient($campaign, Channel::Email, (int) $request->input('customer_id'))
            : null;
        $result = $preview->preview($campaign, Channel::Email, $content->fields, $sample);

        if (($result['message'] ?? null) === null) {
            return ApiError::response('no_recipients', ['channel' => Channel::Email->value]);
        }

        return response($result['message']['html'])->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Content needs an audience (D-29), and only selected channels get content (D-06).
     */
    private function channel(Campaign $campaign, string $channel): Channel|JsonResponse
    {
        $selected = Channel::from($channel);

        if (! $campaign->usesChannel($selected)) {
            return ApiError::response('channel_not_selected', ['channel' => $selected->value]);
        }

        if ($campaign->segment_rule === null) {
            return ApiError::response('audience_not_ready', [], 409);
        }

        return $selected;
    }
}
