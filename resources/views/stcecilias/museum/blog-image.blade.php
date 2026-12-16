@if(count($images) > 1)
    <div class="sch-blog-image-group">
@endif
@foreach($images as $image)
    <figure>
        <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" loading="lazy">
        @if(filled($image['caption']))
            <figcaption>{{ $image['caption'] }}</figcaption>
        @endif
    </figure>
@endforeach
@if(count($images) > 1)
    </div>
@endif
