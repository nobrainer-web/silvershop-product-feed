<?xml version="1.0"?>
<rss xmlns:g="http://base.google.com/ns/1.0" version="2.0">
    <channel>
        <title>$SiteConfig.Title</title>
        <link>$BaseHref</link>
        <description>$SiteConfig.Tagline</description>
        <% loop $FeedItems %>
        <item>
            <title>$Title</title>
            <g:title>$Title</g:title>
            <description>$Description</description>
            <g:description>$Description</g:description>
            <g:id>$ID</g:id>
            <link>$Link</link>
            <g:link>$Link</g:link>
            <g:image_link>$ImageLink</g:image_link>
            <g:price>$Price</g:price>
            <g:condition>$Condition</g:condition>
            <g:gtin>$GTIN</g:gtin>
            <g:availability>$Availability</g:availability>
            <% if $Brand %><g:brand>$Brand</g:brand><% end_if %>
            <% if $GoogleProductCategory %><g:google_product_category>$GoogleProductCategory</g:google_product_category><% end_if %>
            <% if $ItemGroupID %><g:item_group_id>$ItemGroupID</g:item_group_id><% end_if %>
            <% if $MPN %><g:mpn>$MPN</g:mpn><% end_if %>
            <% if $SalePrice %><g:sale_price>$SalePrice</g:sale_price><% end_if %>
            <% if $ProductType %><g:product_type>$ProductType</g:product_type><% end_if %>
            <% if $CustomLabel0 %><g:custom_label_0>$CustomLabel0</g:custom_label_0><% end_if %>
            <% if $CustomLabel1 %><g:custom_label_1>$CustomLabel1</g:custom_label_1><% end_if %>
            <% loop $AdditionalImageLinks %><g:additional_image_link>$Link</g:additional_image_link><% end_loop %>
            <% loop $Shipping %>
            <g:shipping>
                <% if $Country %><g:country>$Country</g:country><% end_if %>
                <% if $Region %><g:region>$Region</g:region><% end_if %>
                <% if $Service %><g:service>$Service</g:service><% end_if %>
                <% if $Price %><g:price>$Price</g:price><% end_if %>
            </g:shipping>
            <% end_loop %>
            <% loop $Extra %><$Tag>$Value</$Tag><% end_loop %>
        </item>
        <% end_loop %>
    </channel>
</rss>
