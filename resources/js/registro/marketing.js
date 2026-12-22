/**
 * Marketing: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/marketing.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'marketing-dashboard': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingDashboard.vue")),
    'marketing-campaigns': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingCampaigns.vue")),
    'marketing-campaign-show': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingCampaignShow.vue")),
    'marketing-content-generator': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingContentGenerator.vue")),
    'marketing-leads': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingLeads.vue")),
    'marketing-leads-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingLeadsView.vue")),
    'marketing-lead-detail': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingLeadDetail.vue")),
    'marketing-lead-forms-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingLeadFormsView.vue")),
    'marketing-lead-form-editor': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingLeadFormEditor.vue")),
    'marketing-lead-form': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingLeadForm.vue")),
    'lead-score-badge': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/LeadScoreBadge.vue")),
    'lead-status-badge': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/LeadStatusBadge.vue")),
    'lead-source-chip': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/LeadSourceChip.vue")),
    'lead-activity-timeline': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/LeadActivityTimeline.vue")),
    'marketing-conversations-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingConversationsView.vue")),
    'conversation-list-item': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/ConversationListItem.vue")),
    'message-bubble': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MessageBubble.vue")),
    'message-day-divider': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MessageDayDivider.vue")),
    'agent-toggle-button': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/AgentToggleButton.vue")),
    'marketing-video-templates-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingVideoTemplatesView.vue")),
    'marketing-video-generator-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingVideoGeneratorView.vue")),
    'marketing-video-queue-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingVideoQueueView.vue")),
    'marketing-brand-kit-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingBrandKitView.vue")),
    'marketing-campaign-generator-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/MarketingCampaignGeneratorView.vue")),
    'voice-comparator-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/VoiceComparatorView.vue")),
    'marketing-publishing-dashboard-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/publishing/PublishingDashboardView.vue")),
    'marketing-publish-campaign-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/publishing/PublishCampaignView.vue")),
    'marketing-pilot-campaigns-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/PilotCampaignsView.vue")),
    'marketing-publication-queue-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/publishing/PublicationQueueView.vue")),
    'marketing-channels-setup-view': diferido(() => import(/* webpackChunkName: "marketing" */ "../components/module/marketing/publishing/ChannelsSetupView.vue")),
};
