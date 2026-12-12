<x-filament-panels::page>
    <x-filament::callout
        color="info"
        icon="heroicon-o-chat-bubble-bottom-center-text"
        heading="Student LMS Chatbot Control & External API Integration"
    >
        <x-slot name="description">
            Admin control center for the student-facing chatbot. 
            Enable or disable the chatbot, connect any external chatbot REST API or webhook (OpenAI, Flowise, Voiceflow, Dify, Botpress, n8n, custom server), 
            customize the Support Assistant name and appearance, or embed live chat widgets.
        </x-slot>
    </x-filament::callout>

    <form wire:submit="save" style="margin-top: 1.5rem;">
        {{ $this->form }}

        <div style="margin-top: 1.5rem; display: flex; justify-content: flex-end;">
            <x-filament::button type="submit" size="lg" icon="heroicon-o-check">
                Save Chatbot Settings
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
