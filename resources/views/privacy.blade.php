@extends('layouts.app')

@section('title', 'Privacy notice')
@section('main_class', 'form-wide')

{{-- PRIVACY NOTICE, written for the Data Privacy Act of 2012 (Republic Act 10173).
     Keep it true to the code: when a feature starts collecting something new,
     sharing it with a new service, or keeping it longer, update this page and
     the "Last updated" date. $contact: PRIVACY_CONTACT in .env, else the address
     our emails come from (config/app.php). --}}
@php($contact = config('app.privacy_contact'))

@section('content')
    <article class="legal">
        <header class="legal-head">
            <h1>Privacy notice</h1>
            <p class="muted">Last updated December 11, 2026</p>
        </header>

        <p class="legal-lead">
            Calajuan is a guide to places to visit in Calauan, Laguna. This page explains what
            we collect about you, why, who can see it, and how to remove it. We follow the
            Data Privacy Act of 2012 (Republic Act 10173).
        </p>

        <nav class="legal-toc" aria-label="On this page">
            <ol>
                <li><a href="#collect">What we collect</a></li>
                <li><a href="#why">Why we use it</a></li>
                <li><a href="#who">Who can see it</a></li>
                <li><a href="#services">Services we use</a></li>
                <li><a href="#keep">How long we keep it</a></li>
                <li><a href="#rights">Your rights</a></li>
                <li><a href="#contact">Contact us</a></li>
            </ol>
        </nav>

        <section id="collect">
            <h2>What we collect</h2>

            <h3>You can browse without an account</h3>
            <p>
                Looking at places, the map and the weather needs no account. Like every
                website, our server sees your internet address when you visit. We use it to
                stop people from guessing passwords, and we don't store it with your name.
            </p>

            <h3>When you create an account</h3>
            <ul>
                <li><strong>Your name and email</strong>, and your password, which we store scrambled so no one can read it, us included.</li>
                <li><strong>A profile photo</strong>, if you add one.</li>
                <li><strong>What you tell us you enjoy</strong>: interests, place types, budget and how far you'd go.</li>
                <li><strong>What you do here</strong>: places you save, places you mark as visited, your notes on them, trip plans, and reviews.</li>
            </ul>

            <h3>Business owners also give us</h3>
            <ul>
                <li>The business's name, type, address and phone number.</li>
                <li>Your role in the business, its registration type and number, and a copy of its business permit.</li>
                <li>The places you list and their details, photos and opening hours.</li>
            </ul>

            <h3>Your location</h3>
            <p>
                We only ask for your location when you use a feature that needs it, such as
                directions or "Use my location", and only after your browser or phone asks
                your permission. We don't save it to your account.
            </p>
        </section>

        <section id="why">
            <h2>Why we use it</h2>
            <ul>
                <li>To run your account: logging in, confirming your email, and resetting a forgotten password.</li>
                <li>To suggest places that match what you enjoy.</li>
                <li>To show directions and plan trips.</li>
                <li>To check that a business owner really runs the business before they can list places.</li>
                <li>To keep the site safe, for example by limiting how often someone can try a password.</li>
            </ul>
            <p>
                We use your information only with your consent, which you give by creating an
                account, and only for running Calajuan. We don't sell it, we don't show ads,
                and we don't send newsletters. The only emails you get are about your account.
            </p>
        </section>

        <section id="who">
            <h2>Who can see it</h2>
            <div class="table-scroll">
                <table class="legal-table">
                    <thead>
                        <tr>
                            <th scope="col">Information</th>
                            <th scope="col">Who can see it</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Your name and photo on a review, and the review itself</td>
                            <td>Everyone</td>
                        </tr>
                        <tr>
                            <td>A business's listed places, with their details and photos</td>
                            <td>Everyone, once approved</td>
                        </tr>
                        <tr>
                            <td>Saved places, visits, notes, trip plans and preferences</td>
                            <td>Only you</td>
                        </tr>
                        <tr>
                            <td>Your email address</td>
                            <td>You and Calajuan's administrators</td>
                        </tr>
                        <tr>
                            <td>Business details and the business permit</td>
                            <td>The owner and Calajuan's administrators</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p>
                Administrators are the Calajuan team members who approve places and business
                owners. They only look at your information for that work.
            </p>
        </section>

        <section id="services">
            <h2>Services we use</h2>
            <p>
                A few outside companies run parts of Calajuan for us. Each one gets only what it
                needs for its job.
            </p>
            <ul>
                <li><strong>Render</strong> runs the website, from Singapore.</li>
                <li><strong>Supabase</strong> stores the database and uploaded files, also in Singapore. Business permits are kept in a private folder that only the website can open.</li>
                <li><strong>Brevo</strong> sends our emails, so it gets your name and email address.</li>
                <li><strong>TomTom</strong> works out directions. It gets the starting point and the place, never your name.</li>
                <li><strong>OpenStreetMap</strong> draws the maps, <strong>Open-Meteo</strong> gives the weather, and <strong>Google Fonts</strong> and <strong>unpkg</strong> supply the lettering and the map tools. Your browser contacts them directly, so they see your internet address, but not who you are.</li>
            </ul>
            <p>
                The Google Maps buttons take you to Google, where Google's own privacy policy applies.
            </p>
        </section>

        <section id="keep">
            <h2>How long we keep it</h2>
            <ul>
                <li><strong>Your account</strong> stays until you delete it.</li>
                <li><strong>Backups</strong> of the database are kept for up to 90 days, locked with a password. After you delete your account, it disappears from the backups within that time.</li>
                <li><strong>Directions</strong> are remembered for up to an hour so repeat requests are faster, and aren't tied to your account.</li>
            </ul>
            <p>
                We protect what we keep: the site only works over a secure connection
                (https), passwords are scrambled, and each part of the database is locked so
                only the website itself can reach it.
            </p>
        </section>

        <section id="rights">
            <h2>Your rights</h2>
            <p>Under the Data Privacy Act, you have the right to:</p>
            <ul>
                <li><strong>Be told</strong> what we collect and why. That's this page.</li>
                <li><strong>See</strong> the information we have about you, and get a copy of it.</li>
                <li><strong>Correct</strong> it. You can change your name, email, photo and preferences under <em>Account settings</em>.</li>
                <li><strong>Have it deleted.</strong> Visitors can delete their account under <em>Account settings</em>. This removes your reviews, saved places, notes, trip plans, preferences and photo for good. Business owners, email us, since your places have to be removed or handed over first.</li>
                <li><strong>Object</strong> to how we use your information, or withdraw your consent, by deleting your account or emailing us.</li>
                <li><strong>Complain</strong> to the National Privacy Commission at <a href="https://privacy.gov.ph" rel="noopener" target="_blank">privacy.gov.ph</a> if you think we've misused your information.</li>
            </ul>
        </section>

        <section id="contact">
            <h2>Contact us</h2>
            @if ($contact)
                <p>
                    For any of the above, or any question about your information, email the
                    Calajuan team at <a href="mailto:{{ $contact }}">{{ $contact }}</a>.
                    We'll answer within 15 days.
                </p>
            @else
                <p>For any of the above, contact the Calajuan team. We'll answer within 15 days.</p>
            @endif
        </section>
    </article>
@endsection
