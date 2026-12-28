@extends('layouts.app')

@section('content')
    @include('elabel.dynamic.catalog.partials.register-form')

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        @include('elabel.dynamic.catalog.partials.register-wizard')
        initArchiveRegister(document.getElementById('archiveRegisterForm'));
    });
    </script>
@endsection
