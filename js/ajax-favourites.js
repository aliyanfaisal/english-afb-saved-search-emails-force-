var $ = jQuery.noConflict();
$(document).ready(function() {
    let items = $(".add-favorite-js");
    if (items.length && typeof ajax_favourites != `undefined` && ajax_favourites.hasOwnProperty("endpoint") && ajax_favourites.hasOwnProperty("nonce")){
        $("> i", items).removeClass("text-danger");
        $.ajax({
            cache: false,
            method: 'GET',
            url: ajax_favourites.endpoint,
            data: {'_wpnonce' : ajax_favourites.nonce }
        }).done(function( data ){
            let ids = Object.values( data.items );
            items.each(function(){
                let item = $(this);
                let id = parseInt( item.attr("data-listid") );
                let i = $( "> i", item);
                if (ids.includes(id)){
                    i.addClass("text-danger");
                }else{
                    i.removeClass("text-danger");
                }
            });
        });
    }
});
