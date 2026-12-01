import apiFetch from '@wordpress/api-fetch';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const mockedApiFetch = apiFetch as unknown as jest.Mock;

type TestGlobals = { wpApiSettings: { root: string; nonce: string } };

describe( 'fetchFromApi error messages', () => {
	let fetchFromApi: ( path: string ) => Promise< unknown >;

	beforeAll( () => {
		( globalThis as unknown as TestGlobals ).wpApiSettings = {
			root: 'http://example.test/wp-json/',
			nonce: 'nonce',
		};

		// Required after the global is defined, as the module reads it on load.
		fetchFromApi = require( '../controls' ).fetchFromApi;
	} );

	beforeEach( () => {
		mockedApiFetch.mockReset();
	} );

	it( 'uses the message from a WordPress API error', async () => {
		mockedApiFetch.mockRejectedValue( { code: 'custom', message: 'Nope' } );

		await expect( fetchFromApi( 'popups' ) ).rejects.toThrow( 'Nope' );
	} );

	it( 'falls back to a generic message when the API error has none', async () => {
		mockedApiFetch.mockRejectedValue( { code: 'custom' } );

		await expect( fetchFromApi( 'popups' ) ).rejects.toThrow(
			'API request failed'
		);
	} );

	it( 'falls back to a generic message for non-object errors', async () => {
		mockedApiFetch.mockRejectedValue( 'boom' );

		await expect( fetchFromApi( 'popups' ) ).rejects.toThrow(
			'Unknown error occurred'
		);
	} );
} );
